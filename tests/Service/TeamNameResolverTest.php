<?php

namespace App\Tests\Service;

use App\Service\TeamNameResolver;
use PHPUnit\Framework\TestCase;

class TeamNameResolverTest extends TestCase
{
    private const NAMES = ['A', 'B', 'C'];

    public function testEachTeamGetsItsFavouriteWhenDifferent(): void
    {
        $result = (new TeamNameResolver())->resolve(['A' => 3, 'B' => 1], ['C' => 2], self::NAMES);

        self::assertSame(['A', 'C'], $result['names']);
        self::assertSame([], $result['notes']);
    }

    public function testClashGoesToTheTeamWithMoreVotes(): void
    {
        $result = (new TeamNameResolver())->resolve(['A' => 5], ['A' => 2, 'B' => 1], self::NAMES);

        // Les deux visent A (5 contre 2) : A reste à l'équipe 1, l'équipe 2 se rabat sur son suivant (B).
        self::assertSame(['A', 'B'], $result['names']);
        self::assertCount(2, $result['notes']);
    }

    public function testNamesAreAlwaysDistinct(): void
    {
        for ($i = 0; $i < 50; ++$i) {
            $result = (new TeamNameResolver())->resolve([], [], self::NAMES);
            self::assertNotSame($result['names'][0], $result['names'][1]);
        }
    }

    public function testTieOnAClashIsDrawnButStaysDistinct(): void
    {
        $result = (new TeamNameResolver())->resolve(['A' => 2], ['A' => 2], self::NAMES);

        self::assertNotSame($result['names'][0], $result['names'][1]);
        self::assertStringContainsString('le sort a désigné', $result['notes'][0]);
    }
}
