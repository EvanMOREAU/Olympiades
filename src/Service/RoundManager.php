<?php

namespace App\Service;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Round;
use App\Entity\RoundEvent;
use App\Entity\RoundParticipant;
use App\Entity\Team;
use App\Enum\GameStatus;
use App\Enum\MiniGame;
use App\Enum\ParticipantStatus;
use App\Enum\RoundStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Déroulé d'une épreuve. Pour l'instant : « Les blagues de tonton » (duels face à face avec remplacement).
 */
class RoundManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BlindTestManager $blindTest,
    ) {
    }

    /** Prépare la prochaine épreuve du programme : tire au sort les joueurs de chaque équipe (l'arbitre ne joue pas). */
    public function prepare(Game $game, int $perTeam, int $teamPoints): Round
    {
        if (GameStatus::Playing !== $game->getStatus()) {
            throw new GameException('Les Olympiades ne sont pas lancées.');
        }
        if (null !== $game->getCurrentRound()) {
            throw new GameException('Une épreuve est déjà en cours.');
        }
        $type = $game->getNextMiniGame() ?? throw new GameException('Toutes les épreuves du programme ont été jouées.');
        if ($teamPoints < 0 || $teamPoints > 1000) {
            throw new GameException('Les points d\'équipe doivent être compris entre 0 et 1000.');
        }
        if ($perTeam < 1) {
            throw new GameException('Il faut au moins 1 joueur par équipe.');
        }

        // Équité : on choisit en priorité ceux qui ont le moins joué, et les deux équipes alignent autant de joueurs.
        $played = $this->participationCounts($game);
        $pools = [];
        foreach ($game->getTeams() as $team) {
            $candidates = array_values($team->getPlayers()->toArray());
            if ([] === $candidates) {
                throw new GameException(\sprintf('%s n\'a aucun joueur disponible.',$team->getName()));
            }
            shuffle($candidates);
            usort($candidates, static fn (Player $a, Player $b) => ($played[$a->getId()] ?? 0) <=> ($played[$b->getId()] ?? 0));
            $pools[] = [$team, $candidates];
        }
        $size = min($perTeam, ...array_map(static fn (array $pool) => \count($pool[1]), $pools));

        $round = new Round($game, $game->getRounds()->count() + 1, $type, $teamPoints);
        foreach ($pools as [$team, $candidates]) {
            $picked = \array_slice($candidates, 0, $size);
            shuffle($picked);
            foreach ($picked as $position => $player) {
                $round->addParticipant(new RoundParticipant($round, $player, $team, $position));
            }
        }
        $game->addRound($round);
        $this->em->persist($round);
        $this->em->flush();

        return $round;
    }

    public function cancel(Round $round): void
    {
        $this->assertStatus($round, RoundStatus::Briefing, 'Seule une épreuve non démarrée peut être annulée.');
        $round->getGame()->getRounds()->removeElement($round);
        $this->em->remove($round);
        $this->em->flush();
    }

    public function start(Round $round): void
    {
        $this->assertStatus($round, RoundStatus::Briefing, 'L\'épreuve a déjà démarré.');
        if (!$round->getType()->isDuel()) {
            // Épreuve « à points » : tous les joueurs tirés au sort sont en piste, l'arbitre compte les points.
            foreach ($round->getParticipants() as $participant) {
                $participant->setStatus(ParticipantStatus::Active);
            }
            $round->setStatus(RoundStatus::Playing);
            $this->log($round, '🎬 C\'est parti !');
            $this->em->flush();

            return;
        }
        foreach ($round->getGame()->getTeams() as $team) {
            $first = $round->getQueue($team)[0] ?? throw new GameException('Une équipe n\'a aucun joueur en lice.');
            $first->setStatus(ParticipantStatus::Active);
        }
        $teams = $round->getGame()->getTeams()->toArray();
        $round->setReaderTeam($teams[random_int(0, \count($teams) - 1)]);
        $round->setStatus(RoundStatus::Playing);
        $this->log($round, '🎬 C\'est parti !');
        $this->em->flush();
    }

    /** L'arbitre annonce que le joueur en piste de $loserTeam a rigolé. */
    public function laughed(Round $round, Team $loserTeam): void
    {
        $this->assertDuel($round);
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        $winnerTeam = $round->getOpponentOf($loserTeam) ?? throw new GameException('Équipe inconnue.');
        $loser = $round->getActive($loserTeam) ?? throw new GameException('Aucun joueur en piste dans cette équipe.');
        $winner = $round->getActive($winnerTeam);

        $loser->setStatus(ParticipantStatus::Eliminated);
        $winner?->incrementLaughs();
        $this->log($round, \sprintf('😂 %s a rigolé ! %s marque 1 point.', $loser->getPlayer()->getName(), $winnerTeam->getName()), $winnerTeam, 1);

        $next = $round->getQueue($loserTeam)[0] ?? null;
        if (null === $next) {
            $this->applyResult($round, $winnerTeam, 'elimination');
        } else {
            $next->setStatus(ParticipantStatus::Active);
            $round->setReaderTeam($loserTeam); // le remplaçant tente à son tour de faire rire
            $this->log($round, \sprintf('🔄 %s remplace %s.', $next->getPlayer()->getName(), $loser->getPlayer()->getName()));
        }
        $this->em->flush();
    }

    /** Les deux joueurs en piste ont rigolé : personne ne marque, les deux équipes envoient leur remplaçant. */
    public function bothLaughed(Round $round): void
    {
        $this->assertDuel($round);
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        $teams = $round->getGame()->getTeams()->toArray();
        $outs = [];
        foreach ($teams as $team) {
            $outs[] = $round->getActive($team) ?? throw new GameException('Aucun joueur en piste dans une des équipes.');
        }

        foreach ($outs as $out) {
            $out->setStatus(ParticipantStatus::Eliminated);
            $out->incrementLaughs();
        }
        $this->log($round, sprintf('😂😂 %s et %s ont rigolé tous les deux ! Personne ne marque.', $outs[0]->getPlayer()->getName(), $outs[1]->getPlayer()->getName()));

        $nexts = array_map(static fn (Team $t) => $round->getQueue($t)[0] ?? null, $teams);
        if (null === $nexts[0] || null === $nexts[1]) {
            // Une équipe n'a plus personne : l'autre l'emporte (égalité si les deux sont à court).
            $this->applyResult($round, null !== $nexts[0] ? $teams[0] : (null !== $nexts[1] ? $teams[1] : null), 'elimination');
        } else {
            foreach ($nexts as $i => $next) {
                $next->setStatus(ParticipantStatus::Active);
                $this->log($round, sprintf('🔄 %s remplace %s.', $next->getPlayer()->getName(), $outs[$i]->getPlayer()->getName()));
            }
            $round->setReaderTeam($teams[random_int(0, 1)]);
        }
        $this->em->flush();
    }

    /** Personne n'a ri : c'est à l'autre équipe de lire. */
    public function nobodyLaughed(Round $round): void
    {
        $this->assertDuel($round);
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        $current = $round->getReaderTeam();
        $round->setReaderTeam($current ? $round->getOpponentOf($current) : $round->getGame()->getTeams()->first());
        $this->em->flush();
    }

    /** Correction manuelle des points d'épreuve. */
    public function adjust(Round $round, Team $team, int $delta): void
    {
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        if (!\in_array($delta, [-5, -1, 1, 5], true) || $team->getGame() !== $round->getGame()) {
            throw new GameException('Correction invalide.');
        }
        if ($round->getType()->hasOwnScoring()) {
            throw new GameException('Dans cette épreuve, les points se comptent tout seuls.');
        }
        $this->log($round, \sprintf('%s %s%d pour %s.', $round->getType()->isDuel() ? '✏️ Correction :' : '✨', $delta > 0 ? '+' : '', $delta, $team->getName()), $team, $delta);
        $this->em->flush();
    }

    /** Fin décidée à la main : l'équipe avec le plus de points d'épreuve gagne (égalité possible). */
    public function finish(Round $round): void
    {
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        if (MiniGame::BlindTest === $round->getType()) {
            // Blind test : la majorité des manches gagnées l'emporte, puis le plus de musiques retrouvées.
            ['winner' => $winner, 'bonus' => $bonus] = $this->blindTest->result($round);
            $this->applyResult($round, $winner, 'manual');
            $extra = intdiv($round->getTeamPoints(), 2);
            if (null !== $bonus && $extra > 0) {
                $bonus->addScore($extra);
                $this->log($round, \sprintf('🎁 Manche bonus : +%d points d\'équipe pour %s.', $extra, $bonus->getName()));
            }
            $this->em->flush();

            return;
        }
        [$a, $b] = $round->getGame()->getTeams()->toArray();
        $diff = $round->getMiniScore($a) <=> $round->getMiniScore($b);
        $this->applyResult($round, match ($diff) { 1 => $a, -1 => $b, default => null }, 'manual');
        $this->em->flush();
    }

    /**
     * Change un joueur de l'épreuve (refus, absence…) sans pénalité : le remplaçant prend sa place dans la file
     * (ou en piste s'il était en train de jouer). Sans remplaçant précisé, on prend le coéquipier qui a le moins joué.
     */
    public function substitute(Round $round, int $participantId, ?int $playerId): void
    {
        $this->assertChangeable($round);
        $out = $this->findChangeable($round, $participantId);
        $team = $out->getTeam();

        $bench = $round->getBench($team);
        if (null === $playerId) {
            $played = $this->participationCounts($round->getGame());
            shuffle($bench);
            usort($bench, static fn (Player $a, Player $b) => ($played[$a->getId()] ?? 0) <=> ($played[$b->getId()] ?? 0));
            $in = $bench[0] ?? throw new GameException('Aucun coéquipier disponible pour le remplacer.');
        } else {
            $in = null;
            foreach ($bench as $candidate) {
                if ($candidate->getId() === $playerId) {
                    $in = $candidate;
                }
            }
            $in ?? throw new GameException('Ce joueur ne peut pas participer à cette épreuve.');
        }

        $replacement = new RoundParticipant($round, $in, $team, $out->getPosition());
        $replacement->setStatus($out->getStatus());
        $round->getParticipants()->removeElement($out);
        $round->addParticipant($replacement);
        $this->log($round, \sprintf('🔄 %s prend la place de %s.', $in->getName(), $out->getPlayer()->getName()));
        $this->em->flush();
    }

    /** Retire un joueur de l'épreuve ; son équipe garde au moins un joueur en lice. */
    public function withdraw(Round $round, int $participantId): void
    {
        $this->assertChangeable($round);
        $out = $this->findChangeable($round, $participantId);
        $team = $out->getTeam();

        $remaining = array_filter($round->getLineup($team), static fn (RoundParticipant $p) => $p !== $out && ParticipantStatus::Eliminated !== $p->getStatus());
        if ([] === $remaining) {
            throw new GameException('C\'est le dernier joueur de son équipe : choisis plutôt un remplaçant.');
        }

        $wasActive = ParticipantStatus::Active === $out->getStatus();
        $round->getParticipants()->removeElement($out);
        $this->log($round, \sprintf('🚪 %s ne joue pas cette épreuve.', $out->getPlayer()->getName()));
        if ($wasActive && $round->getType()->isDuel()) {
            $next = $round->getQueue($team)[0] ?? throw new GameException('Aucun remplaçant en réserve.');
            $next->setStatus(ParticipantStatus::Active);
        }
        $this->em->flush();
    }

    /**
     * Tire une carte au hasard dans le paquet de l'épreuve, sans répéter avant d'avoir épuisé le paquet.
     * Carte par équipe : $team obligatoire ; carte commune : $team ignoré.
     */
    public function drawCard(Round $round, ?Team $team): string
    {
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        $type = $round->getType();
        $mode = $type->cardMode() ?? throw new GameException('Cette épreuve n\'a pas de cartes.');
        $key = 'all' === $mode ? 'all' : 't'.($team?->getId() ?? throw new GameException('Équipe inconnue.'));

        $deck = $type->deck();
        $state = $round->getState();
        $used = $state['used'][$key] ?? [];
        $free = array_values(array_diff(array_keys($deck), $used));
        if ([] === $free) {
            $used = [];
            $free = array_keys($deck);
        }
        $index = $free[random_int(0, \count($free) - 1)];
        $used[] = $index;
        $state['used'][$key] = $used;
        $state['cards'][$key] = $deck[$index];
        $round->setState($state);
        $this->em->flush();

        return $deck[$index];
    }

    /** Passe la main au joueur suivant de l'équipe (relais, orateur suivant…). */
    public function nextActor(Round $round, Team $team): void
    {
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        if (!$round->getType()->hasTurns()) {
            throw new GameException('Tout le monde joue en même temps dans cette épreuve.');
        }
        $lineup = $round->getLineup($team);
        if (\count($lineup) < 2) {
            return;
        }
        $current = $round->getActor($team);
        $index = (int) array_search($current, $lineup, true);
        $next = $lineup[($index + 1) % \count($lineup)];

        $state = $round->getState();
        $state['turn'][(string) $team->getId()] = $next->getId();
        // La carte du joueur précédent ne doit pas rester affichée.
        if ('team' === $round->getType()->cardMode()) {
            unset($state['cards']['t'.$team->getId()]);
        }
        $round->setState($state);
        $this->log($round, \sprintf('👉 %s : au tour de %s.', $team->getName(), $next->getPlayer()->getName()));
        $this->em->flush();
    }

    /** Lance (ou relance) le chrono de l'épreuve ; $stop l'arrête. */
    public function timer(Round $round, bool $stop = false): void
    {
        $this->assertStatus($round, RoundStatus::Playing, 'L\'épreuve n\'est pas en cours.');
        $seconds = $round->getType()->timerSeconds() ?? throw new GameException('Pas de chrono pour cette épreuve.');
        $state = $round->getState();
        if ($stop) {
            if ($round->getTimerLeft() > 0) {
                $state['timerEnd'] = time(); // arrêt : le chrono tombe à zéro, la télé sonne
            }
        } else {
            $state['timerEnd'] = time() + $seconds;
        }
        $round->setState($state);
        $this->em->flush();
    }

    /** Lance (ou arrête) la vidéo explicative des règles sur l'écran de la télé. */
    public function video(Round $round, bool $stop = false): void
    {
        $this->assertStatus($round, RoundStatus::Briefing, 'La vidéo se lance avant le coup d\'envoi.');
        if (null === $round->getType()->video()) {
            throw new GameException('Pas de vidéo pour cette épreuve.');
        }
        $state = $round->getState();
        $state['video'] = ['at' => time(), 'on' => !$stop];
        $round->setState($state);
        $this->em->flush();
    }

    private function assertDuel(Round $round): void
    {
        if (!$round->getType()->isDuel()) {
            throw new GameException('Cette action n\'existe que pour les blagues de tonton.');
        }
    }

    private function assertChangeable(Round $round): void
    {
        if (!\in_array($round->getStatus(), [RoundStatus::Briefing, RoundStatus::Playing], true)) {
            throw new GameException('L\'épreuve est terminée.');
        }
    }

    private function findChangeable(Round $round, int $participantId): RoundParticipant
    {
        $participant = $round->getParticipants()->findFirst(static fn (int $k, RoundParticipant $p) => $p->getId() === $participantId)
            ?? throw new GameException('Joueur inconnu.');
        if (ParticipantStatus::Eliminated === $participant->getStatus()) {
            throw new GameException('Ce joueur a déjà été éliminé.');
        }

        return $participant;
    }

    /** Archive l'épreuve et revient au classement. */
    public function close(Round $round): void
    {
        $this->assertStatus($round, RoundStatus::Finished, 'L\'épreuve n\'est pas terminée.');
        $round->setStatus(RoundStatus::Closed);
        $this->em->flush();
    }

    /** Attribue les points d'équipe : tout au vainqueur, ou moitié-moitié en cas d'égalité. */
    private function applyResult(Round $round, ?Team $winner, string $reason): void
    {
        $round->setStatus(RoundStatus::Finished)->setWinner($winner)->setEndReason($reason);
        $points = $round->getTeamPoints();
        if (null !== $winner) {
            $winner->addScore($points);
            $this->log($round, \sprintf('🏆 %s remporte l\'épreuve ! +%d points d\'équipe.', $winner->getName(), $points));

            return;
        }
        $half = intdiv($points, 2);
        foreach ($round->getGame()->getTeams() as $team) {
            $team->addScore($half);
        }
        $this->log($round, \sprintf('🤝 Égalité parfaite : +%d points d\'équipe pour chaque camp.', $half));
    }

    /** @return array<int, int> nombre d'épreuves jouées par joueur */
    private function participationCounts(Game $game): array
    {
        $counts = [];
        foreach ($game->getRounds() as $round) {
            foreach ($round->getParticipants() as $participant) {
                $id = $participant->getPlayer()->getId();
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private function log(Round $round, string $message, ?Team $team = null, int $points = 0): void
    {
        $round->addEvent(new RoundEvent($round, $message, $team, $points));
    }

    private function assertStatus(Round $round, RoundStatus $expected, string $message): void
    {
        if ($round->getStatus() !== $expected) {
            throw new GameException($message);
        }
    }
}
