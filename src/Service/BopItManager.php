<?php

namespace App\Service;

use App\Entity\Round;
use App\Entity\RoundEvent;
use App\Entity\RoundParticipant;
use App\Entity\Team;
use App\Enum\MiniGame;
use App\Enum\RoundStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Le défi Bop It » : un seul Bop It (le vrai jouet, en mode solo) passe de main en main, une équipe après l'autre.
 * Pour chaque passage, la roulette de l'écran tire un défi (yeux fermés, sur un pied…) qui multiplie le score ;
 * l'arbitre saisit le score annoncé par le Bop It et l'application compte les points, puis appelle le joueur suivant.
 *
 * État dans Round::state['bopit'] : index (passage en cours, on peut faire plusieurs tours), challenge (défi tiré)
 * et turns (passages joués). L'ordre de passage est recalculé à partir des équipes : 1er de chaque équipe, puis 2e…
 */
class BopItManager
{
    public const MAX_RAW_SCORE = 999;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Ordre de passage : on alterne les équipes (1er joueur de chaque équipe, puis 2e…).
     *
     * @return list<RoundParticipant>
     */
    public function order(Round $round): array
    {
        $lanes = array_map(static fn (Team $t) => $round->getLineup($t), $round->getGame()->getTeams()->toArray());
        $order = [];
        $depth = max(array_map('count', $lanes) ?: [0]);
        for ($i = 0; $i < $depth; ++$i) {
            foreach ($lanes as $lane) {
                if (isset($lane[$i])) {
                    $order[] = $lane[$i];
                }
            }
        }

        return $order;
    }

    /** Joueur dont c'est le tour. */
    public function current(Round $round): ?RoundParticipant
    {
        $order = $this->order($round);

        return [] === $order ? null : $order[$round->getBopIt()['index'] % \count($order)];
    }

    /**
     * Tire un défi au hasard (jamais deux fois de suite le même).
     *
     * @return array{label: string, mult: int, n: int}
     */
    public function draw(Round $round): array
    {
        $this->assertPlaying($round);
        $challenges = $round->getType()->challenges();
        $bop = $round->getBopIt();
        $previous = $bop['challenge']['label'] ?? ($bop['turns'] ? $bop['turns'][\count($bop['turns']) - 1]['challenge'] : null);
        $pool = array_values(array_filter($challenges, static fn (array $c) => $c['label'] !== $previous)) ?: $challenges;
        $pick = $pool[random_int(0, \count($pool) - 1)];
        $bop['challenge'] = ['label' => $pick['label'], 'mult' => $pick['mult'], 'n' => ($bop['challenge']['n'] ?? \count($bop['turns'])) + 1];
        $this->save($round, $bop);

        return $bop['challenge'];
    }

    /** Score annoncé par le Bop It pour le joueur en cours : multiplié par le défi, puis on passe au suivant. */
    public function score(Round $round, int $raw): void
    {
        $this->assertPlaying($round);
        if ($raw < 0 || $raw > self::MAX_RAW_SCORE) {
            throw new GameException(\sprintf('Le score doit être compris entre 0 et %d.', self::MAX_RAW_SCORE));
        }
        $current = $this->current($round) ?? throw new GameException('Aucun joueur en lice.');
        $bop = $round->getBopIt();
        $challenge = $bop['challenge'] ?? throw new GameException('Tire d\'abord le défi de ce joueur.');
        $points = $raw * $challenge['mult'];
        $team = $current->getTeam();

        $bop['turns'][] = ['player' => $current->getPlayer()->getName(), 'team' => $team->getId(), 'raw' => $raw, 'mult' => $challenge['mult'], 'points' => $points, 'challenge' => $challenge['label']];
        ++$bop['index'];
        $bop['challenge'] = null;
        $round->addEvent(new RoundEvent($round, \sprintf(
            '🕹️ %s : %d%s = %d point%s pour %s !',
            $current->getPlayer()->getName(), $raw, $challenge['mult'] > 1 ? ' × '.$challenge['mult'] : '', $points, $points > 1 ? 's' : '', $team->getName(),
        ), $team, $points));
        $this->save($round, $bop);
    }

    /** Passe le joueur en cours sans score (absent, refuse de jouer…). */
    public function skip(Round $round): void
    {
        $this->assertPlaying($round);
        $current = $this->current($round) ?? throw new GameException('Aucun joueur en lice.');
        $bop = $round->getBopIt();
        ++$bop['index'];
        $bop['challenge'] = null;
        $round->addEvent(new RoundEvent($round, \sprintf('⏭ %s passe son tour.', $current->getPlayer()->getName())));
        $this->save($round, $bop);
    }

    /**
     * Données d'affichage : joueur en cours, défi, tour, meilleur score, passages joués.
     *
     * @return array<string, mixed>
     */
    public function view(Round $round): array
    {
        $bop = $round->getBopIt();
        $order = $this->order($round);
        $count = max(1, \count($order));
        $current = [] === $order ? null : $order[$bop['index'] % $count];
        $next = \count($order) > 1 ? $order[($bop['index'] + 1) % $count] : null;
        $best = null;
        foreach ($bop['turns'] as $turn) {
            if (null === $best || $turn['points'] > $best['points']) {
                $best = $turn;
            }
        }

        return [
            'current' => $current,
            'next' => $next,
            'challenge' => $bop['challenge'],
            'lap' => intdiv($bop['index'], $count) + 1,
            'step' => $bop['index'] % $count + 1,
            'total' => \count($order),
            'turns' => array_reverse($bop['turns']),
            'best' => $best,
            'challenges' => $round->getType()->challenges(),
        ];
    }

    private function assertPlaying(Round $round): void
    {
        if (MiniGame::BopIt !== $round->getType()) {
            throw new GameException('Cette action n\'existe que pour le défi Bop It.');
        }
        if (RoundStatus::Playing !== $round->getStatus()) {
            throw new GameException('L\'épreuve n\'est pas en cours.');
        }
    }

    /** @param array<string, mixed> $bop */
    private function save(Round $round, array $bop): void
    {
        $state = $round->getState();
        $state['bopit'] = $bop;
        $round->setState($state);
        $this->em->flush();
    }
}
