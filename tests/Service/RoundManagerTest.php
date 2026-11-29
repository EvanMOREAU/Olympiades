<?php

namespace App\Tests\Service;

use App\Entity\Game;
use App\Enum\MiniGame;
use App\Enum\RoundStatus;
use App\Service\GameException;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Tests\DatabaseTestCase;

class RoundManagerTest extends DatabaseTestCase
{
    private RoundManager $rounds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rounds = static::getContainer()->get(RoundManager::class);
    }

    private function playingGame(MiniGame ...$program): Game
    {
        $manager = static::getContainer()->get(GameManager::class);
        $game = $manager->create('Soirée test');
        foreach (['A1', 'A2', 'B1', 'B2'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->first());
        $game->setProgram([]); // par défaut, le programme contient toutes les épreuves
        foreach ($program as $type) {
            $manager->addToProgram($game, $type);
        }
        $manager->startGame($game);
        $manager->finishNaming($game);

        return $game;
    }

    public function testPrepareRequiresPlayingGame(): void
    {
        $game = static::getContainer()->get(GameManager::class)->create('Soirée test');

        $this->expectException(GameException::class);
        $this->rounds->prepare($game, 2, 10);
    }

    public function testPrepareFieldsEqualTeamsAndRefusesSecondRound(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal, MiniGame::MotInterdit);
        $round = $this->rounds->prepare($game, 5, 10);

        // 2 joueurs par équipe disponibles : on ne peut pas en aligner plus.
        [$a, $b] = $game->getTeams()->toArray();
        self::assertCount(2, $round->getLineup($a));
        self::assertCount(2, $round->getLineup($b));
        self::assertSame(RoundStatus::Briefing, $round->getStatus());

        $this->expectException(GameException::class);
        $this->rounds->prepare($game, 2, 10);
    }

    public function testPrepareValidatesPoints(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);

        $this->expectException(GameException::class);
        $this->rounds->prepare($game, 2, 5000);
    }

    public function testPointsRoundWinnerTakesTeamPoints(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);
        $round = $this->rounds->prepare($game, 2, 10);
        $this->rounds->start($round);
        self::assertSame(RoundStatus::Playing, $round->getStatus());

        [$a, $b] = $game->getTeams()->toArray();
        $this->rounds->adjust($round, $a, 1);
        $this->rounds->adjust($round, $a, 5);
        $this->rounds->adjust($round, $b, 1);
        $this->rounds->finish($round);

        self::assertSame($a, $round->getWinner());
        self::assertSame(10, $a->getScore());
        self::assertSame(0, $b->getScore());
    }

    public function testTieSplitsPointsEvenly(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);
        $round = $this->rounds->prepare($game, 2, 10);
        $this->rounds->start($round);
        $this->rounds->finish($round);

        [$a, $b] = $game->getTeams()->toArray();
        self::assertNull($round->getWinner());
        self::assertSame(5, $a->getScore());
        self::assertSame(5, $b->getScore());
    }

    public function testAdjustRejectsArbitraryDeltas(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);
        $round = $this->rounds->prepare($game, 2, 10);
        $this->rounds->start($round);

        $this->expectException(GameException::class);
        $this->rounds->adjust($round, $game->getTeams()->first(), 100);
    }

    public function testCancelOnlyBeforeStart(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);
        $round = $this->rounds->prepare($game, 2, 10);
        $this->rounds->start($round);

        $this->expectException(GameException::class);
        $this->rounds->cancel($round);
    }

    public function testNextRoundPrefersPlayersWhoPlayedLess(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal, MiniGame::MotInterdit);
        $first = $this->rounds->prepare($game, 1, 10);
        $firstIds = array_map(static fn ($p) => $p->getPlayer()->getId(), $first->getParticipants()->toArray());
        $this->rounds->start($first);
        $this->rounds->finish($first);
        $this->rounds->close($first);

        $second = $this->rounds->prepare($game, 1, 10);
        $secondIds = array_map(static fn ($p) => $p->getPlayer()->getId(), $second->getParticipants()->toArray());

        self::assertSame([], array_intersect($firstIds, $secondIds), 'Chacun joue avant que quelqu\'un rejoue.');
    }

    public function testSubstituteReplacesAPlayerWithTheChosenTeammate(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);
        $round = $this->rounds->prepare($game, 1, 10);
        [$a] = $game->getTeams()->toArray();
        $out = $round->getLineup($a)[0];
        $bench = $round->getBench($a);
        self::assertNotEmpty($bench);
        $chosen = $bench[0];

        $this->rounds->substitute($round, $out->getId(), $chosen->getId());

        $names = array_map(static fn ($p) => $p->getPlayer(), $round->getLineup($a));
        self::assertContains($chosen, $names);
        self::assertNotContains($out->getPlayer(), $names);
        // Le joueur remplacé retourne sur le banc : on peut le rappeler.
        self::assertContains($out->getPlayer(), $round->getBench($a));
    }

    public function testSubstituteRejectsAPlayerAlreadyInTheRound(): void
    {
        $game = $this->playingGame(MiniGame::GobeletInfernal);
        $round = $this->rounds->prepare($game, 2, 10);
        [$a] = $game->getTeams()->toArray();
        [$first, $second] = $round->getLineup($a);

        $this->expectException(GameException::class);
        $this->rounds->substitute($round, $first->getId(), $second->getPlayer()->getId());
    }
}
