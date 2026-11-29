<?php

namespace App\Service;

use Random\Randomizer;

/**
 * Attribue un nom distinct à chacune des deux équipes à partir de leurs votes.
 *
 *  1. Chaque équipe vise le nom le plus voté par ses joueurs (égalité interne : tirage au sort).
 *  2. Si les deux visent le même nom, il revient à l'équipe qui l'a le plus voté
 *     (égalité : tirage au sort).
 *  3. L'équipe perdante prend alors son meilleur nom suivant (même règle d'égalité).
 */
class TeamNameResolver
{
    private readonly Randomizer $rng;

    public function __construct(?Randomizer $rng = null)
    {
        $this->rng = $rng ?? new Randomizer();
    }

    /**
     * @param array<string, int> $tallyA votes de l'équipe A, indexés par nom (les noms absents valent 0)
     * @param array<string, int> $tallyB votes de l'équipe B
     * @param list<string>       $names  tous les noms disponibles
     *
     * @return array{names: array{0: string, 1: string}, notes: list<string>}
     */
    public function resolve(array $tallyA, array $tallyB, array $names, string $labelA = 'Équipe A', string $labelB = 'Équipe B'): array
    {
        $notes = [];
        $a = $this->pickTop($tallyA, $names, []);
        $b = $this->pickTop($tallyB, $names, []);

        if ($a !== $b) {
            return ['names' => [$a, $b], 'notes' => $notes];
        }

        $votesA = $tallyA[$a] ?? 0;
        $votesB = $tallyB[$a] ?? 0;
        if ($votesA === $votesB) {
            $aWins = 0 === $this->rng->getInt(0, 1);
            $notes[] = \sprintf('Les deux équipes voulaient « %s » avec %d vote(s) chacune : le sort a désigné %s.', $a, $votesA, $aWins ? $labelA : $labelB);
        } else {
            $aWins = $votesA > $votesB;
            $notes[] = \sprintf('Les deux équipes voulaient « %s » : %s l\'emporte avec %d vote(s) contre %d.', $a, $aWins ? $labelA : $labelB, max($votesA, $votesB), min($votesA, $votesB));
        }

        $loserTally = $aWins ? $tallyB : $tallyA;
        $fallback = $this->pickTop($loserTally, $names, [$a]);
        $notes[] = \sprintf('%s se rabat sur « %s » (%d vote(s)).', $aWins ? $labelB : $labelA, $fallback, $loserTally[$fallback] ?? 0);

        return ['names' => $aWins ? [$a, $fallback] : [$fallback, $a], 'notes' => $notes];
    }

    /**
     * @param array<string, int> $tally
     * @param list<string>       $names
     * @param list<string>       $excluded
     */
    private function pickTop(array $tally, array $names, array $excluded): string
    {
        $candidates = array_values(array_diff($names, $excluded));
        $max = max(array_map(static fn (string $n) => $tally[$n] ?? 0, $candidates));
        $tied = array_values(array_filter($candidates, static fn (string $n) => ($tally[$n] ?? 0) === $max));

        return $tied[$this->rng->getInt(0, \count($tied) - 1)];
    }
}
