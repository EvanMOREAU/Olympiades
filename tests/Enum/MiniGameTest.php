<?php

namespace App\Tests\Enum;

use App\Enum\MiniGame;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MiniGameTest extends TestCase
{
    /** @return iterable<string, array{MiniGame}> */
    public static function games(): iterable
    {
        foreach (MiniGame::cases() as $game) {
            yield $game->value => [$game];
        }
    }

    #[DataProvider('games')]
    public function testEveryGameHasACompleteSpec(MiniGame $game): void
    {
        self::assertNotSame('', $game->label());
        self::assertNotSame('', $game->emoji());
        self::assertNotSame('', $game->tagline());
        self::assertGreaterThanOrEqual(1, $game->defaultPerTeam());
        self::assertNotSame([], $game->rules());
        self::assertSame([] !== $game->deck(), null !== $game->deckLabel(), 'Un paquet de cartes va avec un intitulé.');
        self::assertSame([] !== $game->deck(), null !== $game->cardMode());
    }

    public function testOnlyJokesIsADuel(): void
    {
        $duels = array_filter(MiniGame::cases(), static fn (MiniGame $g) => $g->isDuel());
        self::assertSame([MiniGame::JokesOfTonton], array_values($duels));
    }

    public function testTimedGames(): void
    {
        self::assertSame(30, MiniGame::TransfertBonbons->timerSeconds());
        self::assertNull(MiniGame::GobeletInfernal->timerSeconds());
    }

    public function testSpecsFileCoversEveryCaseExactly(): void
    {
        $specs = require \dirname(__DIR__, 2).'/config/minigames.php';
        self::assertEqualsCanonicalizing(array_map(static fn (MiniGame $g) => $g->value, MiniGame::cases()), array_keys($specs));
    }
}
