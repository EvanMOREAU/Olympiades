<?php

namespace App\Service;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Team;
use App\Enum\GameStatus;
use App\Repository\GameRepository;
use Doctrine\ORM\EntityManagerInterface;

final class GameManager
{
    public const TEAM_SIZE = 10;
    public const MAX_PLAYERS = self::TEAM_SIZE * 2;

    /** Sans 0/O/1/I pour éviter les confusions à l'écran */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 5;

    private const TEAM_PRESETS = [
        ['Les Phénix', '#ff5a36'],
        ['Les Tempêtes', '#2de2e6'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GameRepository $games,
    ) {
    }

    public function createGame(string $name): Game
    {
        $name = trim($name);
        if ('' === $name) {
            $name = 'Les Olympiades des 104 ans';
        }

        $game = new Game($this->generateCode(), mb_substr($name, 0, 80), bin2hex(random_bytes(16)));
        foreach (self::TEAM_PRESETS as $position => [$teamName, $color]) {
            new Team($game, $teamName, $color, $position);
        }

        $this->em->persist($game);
        $this->em->flush();

        return $game;
    }

    public function addPlayer(Game $game, string $name): Player
    {
        if (!\in_array($game->getStatus(), [GameStatus::Lobby, GameStatus::Teams], true)) {
            throw new GameException('Cette partie a déjà commencé, impossible de la rejoindre.');
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $length = mb_strlen($name);
        if ($length < 2 || $length > 20) {
            throw new GameException('Ton pseudo doit faire entre 2 et 20 caractères.');
        }
        if ($game->getPlayers()->count() >= self::MAX_PLAYERS) {
            throw new GameException(sprintf('La partie est complète (%d joueurs).', self::MAX_PLAYERS));
        }
        foreach ($game->getPlayers() as $existing) {
            if (mb_strtolower($existing->getName()) === mb_strtolower($name)) {
                throw new GameException('Ce pseudo est déjà pris dans cette partie.');
            }
        }

        $player = new Player($game, $name, bin2hex(random_bytes(16)));
        $this->em->persist($player);
        $this->em->flush();

        return $player;
    }

    /** Répartit aléatoirement tous les joueurs dans les équipes (10 + 10 max). Relançable pour re-mélanger. */
    public function formTeams(Game $game): void
    {
        if (!\in_array($game->getStatus(), [GameStatus::Lobby, GameStatus::Teams], true)) {
            throw new GameException('Les équipes ne peuvent plus être refaites une fois la partie lancée.');
        }

        $players = $game->getPlayers()->getValues();
        if (\count($players) < 2) {
            throw new GameException('Il faut au moins 2 joueurs pour former les équipes.');
        }

        shuffle($players);
        $teams = $game->getTeams()->getValues();
        foreach ($players as $i => $player) {
            $player->setTeam($teams[$i % \count($teams)]);
        }

        $game->setStatus(GameStatus::Teams);
        $this->em->flush();
    }

    /** Déplace un joueur vers une autre équipe (les tailles ne sont volontairement pas bloquées : c'est l'admin qui équilibre). */
    public function movePlayer(Game $game, int $playerId, int $teamId): void
    {
        if (!\in_array($game->getStatus(), [GameStatus::Teams, GameStatus::Running], true)) {
            throw new GameException("Forme d'abord les équipes.");
        }

        $player = $game->findPlayerById($playerId) ?? throw new GameException('Joueur introuvable.');
        $team = $game->findTeamById($teamId) ?? throw new GameException('Équipe introuvable.');

        $player->setTeam($team);
        $this->em->flush();
    }

    public function removePlayer(Game $game, int $playerId): void
    {
        $player = $game->findPlayerById($playerId) ?? throw new GameException('Joueur introuvable.');

        $game->getPlayers()->removeElement($player);
        $this->em->remove($player);
        $this->em->flush();
    }

    public function start(Game $game): void
    {
        if (GameStatus::Teams !== $game->getStatus()) {
            throw new GameException("Forme d'abord les équipes avant de lancer la partie.");
        }
        if ([] !== $game->getUnassignedPlayers()) {
            throw new GameException('Place tous les joueurs dans une équipe avant de lancer.');
        }
        foreach ($game->getTeams() as $team) {
            if ($team->getPlayers()->isEmpty()) {
                throw new GameException(sprintf('L\'équipe « %s » est vide.', $team->getName()));
            }
        }

        $game->setStatus(GameStatus::Running);
        $this->em->flush();
    }

    private function generateCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
                $code .= self::CODE_ALPHABET[random_int(0, \strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (null !== $this->games->findOneByCode($code));

        return $code;
    }
}
