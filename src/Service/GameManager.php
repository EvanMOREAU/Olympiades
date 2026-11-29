<?php

namespace App\Service;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\TeamNameVote;
use App\Enum\MiniGame;
use App\Enum\GameStatus;
use App\Repository\GameRepository;
use Doctrine\ORM\EntityManagerInterface;

class GameManager
{
    /** Alphabet sans caractères ambigus (0/O, 1/I/L). */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 5;

    /** @var list<array{name: string, color: string, emoji: string}> */
    private const TEAM_PRESETS = [
        ['name' => 'Équipe rouge', 'color' => '#ff5a3c', 'emoji' => '🔴'],
        ['name' => 'Équipe bleue', 'color' => '#25b4ff', 'emoji' => '🔵'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GameRepository $games,
        private readonly TeamNameResolver $resolver,
        private readonly DubbingManager $dubbing,
    ) {
    }

    /** Règle la capacité de la partie (jamais en dessous du nombre de joueurs déjà inscrits). */
    public function setMaxPlayers(Game $game, int $max): void
    {
        if (!\in_array($game->getStatus(), [GameStatus::Lobby, GameStatus::Teams], true)) {
            throw new GameException('La capacité ne se règle plus une fois la partie lancée.');
        }
        $this->assertCapacity($max);
        if ($max < $game->getPlayers()->count()) {
            throw new GameException(\sprintf('Il y a déjà %d joueurs inscrits.', $game->getPlayers()->count()));
        }
        $game->setMaxPlayers($max);
        // Une équipe ne peut pas dépasser la nouvelle taille : on exige un rééquilibrage manuel plutôt que d'éjecter quelqu'un.
        foreach ($game->getTeams() as $team) {
            if ($team->getPlayers()->count() > $game->getTeamSize()) {
                throw new GameException(\sprintf('%s a trop de joueurs pour cette capacité : rééquilibre les équipes d\'abord.', $team->getName()));
            }
        }
        $this->em->flush();
    }

    private function assertCapacity(int $max): void
    {
        if ($max < Game::MIN_PLAYERS_LIMIT || $max > Game::MAX_PLAYERS_LIMIT) {
            throw new GameException(\sprintf('La capacité doit être comprise entre %d et %d joueurs.', Game::MIN_PLAYERS_LIMIT, Game::MAX_PLAYERS_LIMIT));
        }
    }

    /** Délai sans signe de vie de l'hôte avant fermeture d'une partie qui n'a pas démarré. */
    public const ABANDON_AFTER = 'PT3M';

    /** Délai (plus généreux) pour une partie démarrée : un plantage ou une veille ne doit pas effacer les scores. */
    public const ABANDON_STARTED_AFTER = 'PT6H';

    /** Ferme complètement une partie (joueurs, équipes, épreuves : tout est supprimé). */
    public function close(Game $game): void
    {
        $this->dubbing->purge($game);
        $this->em->remove($game);
        $this->em->flush();
    }

    /** L'écran de l'hôte est toujours là. */
    public function touch(Game $game): void
    {
        if (time() - $game->getLastSeenAt()->getTimestamp() < 10) {
            return;
        }
        $game->touch();
        $this->em->flush();
    }

    /** Supprime les parties abandonnées (plus d'hôte) ; renvoie leur nombre. */
    public function purgeAbandoned(): int
    {
        $now = new \DateTimeImmutable();
        $stale = $this->games->findAbandoned(
            $now->sub(new \DateInterval(self::ABANDON_AFTER)),
            $now->sub(new \DateInterval(self::ABANDON_STARTED_AFTER)),
        );
        foreach ($stale as $game) {
            $this->close($game);
        }

        return \count($stale);
    }

    public function create(string $name, int $maxPlayers = Game::DEFAULT_MAX_PLAYERS): Game
    {
        $name = $this->cleanName($name, 3, 60, 'Le nom de la partie');
        $this->assertCapacity($maxPlayers);

        do {
            $code = $this->generateCode();
        } while (null !== $this->games->findOneBy(['code' => $code]));

        $game = new Game($code, $name, bin2hex(random_bytes(16)));
        $game->setMaxPlayers($maxPlayers);
        $this->em->persist($game);
        $this->em->flush();

        return $game;
    }

    public function join(Game $game, string $name): Player
    {
        if (!\in_array($game->getStatus(), [GameStatus::Lobby, GameStatus::Teams], true)) {
            throw new GameException('Cette partie a déjà commencé : impossible de la rejoindre.');
        }
        if ($game->isFull()) {
            throw new GameException(\sprintf('La partie est complète (%d joueurs).', $game->getMaxPlayers()));
        }

        $name = $this->cleanName($name, 2, 20, 'Ton pseudo');
        foreach ($game->getPlayers() as $existing) {
            if (mb_strtolower($existing->getName()) === mb_strtolower($name)) {
                throw new GameException('Ce pseudo est déjà pris dans la partie, choisis-en un autre.');
            }
        }

        $player = new Player($game, $name, bin2hex(random_bytes(16)));
        $game->addPlayer($player);
        $this->em->persist($player);
        $this->em->flush();

        return $player;
    }

    /** Ferme les inscriptions et pré-crée 2 équipes équilibrées. */
    public function startTeamBuilding(Game $game): void
    {
        $this->assertStatus($game, GameStatus::Lobby, 'Les équipes sont déjà créées.');
        if ($game->getPlayers()->count() < 2) {
            throw new GameException('Il faut au moins 2 joueurs pour former les équipes.');
        }

        foreach (self::TEAM_PRESETS as $i => $preset) {
            $game->addTeam(new Team($game, $preset['name'], $preset['color'], $preset['emoji'], $i));
        }
        $game->setStatus(GameStatus::Teams);
        $this->distribute($game);
        $this->em->flush();
    }

    /** Redistribue aléatoirement tous les joueurs dans les équipes. */
    public function shuffle(Game $game): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Les équipes ne sont pas modifiables.');
        $this->distribute($game);
        $this->em->flush();
    }

    /** Annule la composition et ré-ouvre les inscriptions. */
    public function reopenLobby(Game $game): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Impossible de ré-ouvrir les inscriptions.');
        foreach ($game->getPlayers() as $player) {
            $player->setTeam(null)->setReferee(false);
        }
        $this->em->flush();
        foreach ($game->getTeams()->toArray() as $team) {
            $game->getTeams()->removeElement($team);
        }
        $game->setStatus(GameStatus::Lobby);
        $this->em->flush();
    }

    public function movePlayer(Player $player, ?Team $team): void
    {
        $game = $player->getGame();
        $this->assertStatus($game, GameStatus::Teams, 'Les équipes ne sont pas modifiables.');
        if (null !== $team) {
            if ($team->getGame() !== $game) {
                throw new GameException('Équipe inconnue.');
            }
            if ($team !== $player->getTeam() && $team->getPlayers()->count() >= $game->getTeamSize()) {
                throw new GameException(\sprintf('%s est déjà au complet (%d joueurs).', $team->getName(), $game->getTeamSize()));
            }
        }
        $this->reassign($player, $team);
        $this->em->flush();
    }

    /**
     * Bascule le rôle d'arbitre d'un joueur (deux au maximum). Un arbitre est d'abord un joueur : il joue
     * les épreuves comme les autres, son téléphone sert en plus à juger l'équipe qu'il surveille.
     */
    public function toggleReferee(Player $player): void
    {
        $game = $player->getGame();
        $this->assertStatus($game, GameStatus::Teams, 'Les arbitres se choisissent pendant la composition des équipes.');
        if ($player->isReferee()) {
            $player->setReferee(false);
        } else {
            if (\count($game->getReferees()) >= Game::MAX_REFEREES) {
                throw new GameException(\sprintf('Il y a déjà %d arbitres : retire-en un d\'abord.', Game::MAX_REFEREES));
            }
            $player->setReferee(true);
        }
        $this->em->flush();
    }

    public function kick(Player $player): void
    {
        $game = $player->getGame();
        if (!\in_array($game->getStatus(), [GameStatus::Lobby, GameStatus::Teams], true)) {
            throw new GameException('Impossible d\'exclure un joueur en cours de partie.');
        }
        $this->reassign($player, null);
        $game->removePlayer($player);
        $this->em->remove($player);
        $this->em->flush();
    }

    public function renameTeam(Team $team, string $name): void
    {
        $team->setName($this->cleanName($name, 2, 30, 'Le nom de l\'équipe'));
        $this->em->flush();
    }

    /** Valide les équipes et lance les Olympiades. */
    public function startGame(Game $game): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Les équipes ne sont pas prêtes.');
        if ([] === $game->getReferees()) {
            throw new GameException('Désigne d\'abord au moins un arbitre (deux idéalement, un par équipe).');
        }
        if ([] !== $game->getUnassignedPlayers()) {
            throw new GameException('Certains joueurs n\'ont pas encore d\'équipe.');
        }
        foreach ($game->getTeams() as $team) {
            if ($team->getPlayers()->isEmpty()) {
                throw new GameException(\sprintf('%s n\'a aucun joueur.', $team->getName()));
            }
        }
        if ([] === $game->getProgram()) {
            throw new GameException('Ajoute au moins une épreuve au programme.');
        }
        if (Game::PROGRAM_RANDOM === $game->getProgramMode()) {
            $program = $game->getProgram();
            shuffle($program);
            $game->setProgram($program); // l'ordre tiré au sort est figé pour la soirée
        }
        $game->setStatus(GameStatus::Naming);
        $this->em->flush();
    }

    // ---- Programme des épreuves ------------------------------------------

    public function addToProgram(Game $game, MiniGame $type): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Le programme se règle avant le lancement.');
        $program = $game->getProgram();
        if (\count($program) >= Game::MAX_PROGRAM) {
            throw new GameException(\sprintf('Le programme est limité à %d épreuves.', Game::MAX_PROGRAM));
        }
        $program[] = $type;
        $game->setProgram($program);
        $this->em->flush();
    }

    public function removeFromProgram(Game $game, int $index): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Le programme se règle avant le lancement.');
        $program = $game->getProgram();
        if (!isset($program[$index])) {
            throw new GameException('Épreuve inconnue.');
        }
        array_splice($program, $index, 1);
        $game->setProgram($program);
        $this->em->flush();
    }

    /** Décale une épreuve vers le haut (-1) ou le bas (+1). */
    public function moveInProgram(Game $game, int $index, int $delta): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Le programme se règle avant le lancement.');
        $program = $game->getProgram();
        $target = $index + $delta;
        if (!isset($program[$index], $program[$target])) {
            return;
        }
        [$program[$index], $program[$target]] = [$program[$target], $program[$index]];
        $game->setProgram($program);
        $this->em->flush();
    }

    public function setProgramMode(Game $game, string $mode): void
    {
        $this->assertStatus($game, GameStatus::Teams, 'Le programme se règle avant le lancement.');
        if (!\in_array($mode, [Game::PROGRAM_ORDERED, Game::PROGRAM_RANDOM], true)) {
            throw new GameException('Mode inconnu.');
        }
        $game->setProgramMode($mode);
        $this->em->flush();
    }

    /** Clôt la soirée : le classement final est révélé. */
    public function finishGame(Game $game): void
    {
        $this->assertStatus($game, GameStatus::Playing, 'La soirée n\'est pas en cours.');
        if (null !== $game->getCurrentRound()) {
            throw new GameException('Termine d\'abord l\'épreuve en cours.');
        }
        $game->setStatus(GameStatus::Finished);
        $this->em->flush();
    }

    /** Un joueur coche / décoche un nom pour son équipe (2 votes maximum). */
    public function toggleVote(Player $player, int $nameIndex): void
    {
        $this->assertStatus($player->getGame(), GameStatus::Naming, 'Le vote des noms n\'est pas ouvert.');
        if (null === $player->getTeam()) {
            throw new GameException('Tu n\'as pas encore d\'équipe.');
        }
        $name = TeamNames::ALL[$nameIndex] ?? throw new GameException('Nom inconnu.');

        $existing = $player->getVotes()->findFirst(static fn (int $k, TeamNameVote $v) => $v->getName() === $name);
        if (null !== $existing) {
            $player->getVotes()->removeElement($existing);
        } else {
            if ($player->getVotes()->count() >= TeamNames::VOTES_PER_PLAYER) {
                throw new GameException(\sprintf('Tu as déjà utilisé tes %d votes : retire-en un pour changer.', TeamNames::VOTES_PER_PLAYER));
            }
            $player->getVotes()->add(new TeamNameVote($player, $name));
        }
        $this->em->flush();
    }

    /** Clôt le vote : attribue des noms distincts aux équipes et lance les Olympiades. */
    public function finishNaming(Game $game): void
    {
        $this->assertStatus($game, GameStatus::Naming, 'Le vote des noms n\'est pas en cours.');
        [$a, $b] = $game->getTeams()->toArray();

        $result = $this->resolver->resolve($a->getVoteCounts(), $b->getVoteCounts(), TeamNames::ALL, $a->getName(), $b->getName());
        $a->setName($result['names'][0]);
        $b->setName($result['names'][1]);
        $a->setEmoji(TeamNames::emojiFor($a->getName()) ?? $a->getEmoji());
        $b->setEmoji(TeamNames::emojiFor($b->getName()) ?? $b->getEmoji());
        $game->setNamingNotes($result['notes']);
        $game->setStatus(GameStatus::Playing);
        $this->em->flush();
    }

    private function distribute(Game $game): void
    {
        $players = $game->getPlayers()->toArray();
        shuffle($players);
        $teams = $game->getTeams()->toArray();
        foreach ($players as $i => $player) {
            $this->reassign($player, $teams[$i % \count($teams)]);
        }
    }

    /** Maintient les deux côtés de la relation Team ↔ Player cohérents en mémoire. */
    private function reassign(Player $player, ?Team $team): void
    {
        $player->getTeam()?->getPlayers()->removeElement($player);
        $player->setTeam($team);
        if (null !== $team && !$team->getPlayers()->contains($player)) {
            $team->getPlayers()->add($player);
        }
    }

    private function assertStatus(Game $game, GameStatus $expected, string $message): void
    {
        if ($game->getStatus() !== $expected) {
            throw new GameException($message);
        }
    }

    private function cleanName(string $raw, int $min, int $max, string $label): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '');
        $length = mb_strlen($name);
        if ($length < $min || $length > $max) {
            throw new GameException(\sprintf('%s doit contenir entre %d et %d caractères.', $label, $min, $max));
        }

        return $name;
    }

    private function generateCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
            $code .= self::CODE_ALPHABET[random_int(0, \strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
