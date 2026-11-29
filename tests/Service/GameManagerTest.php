<?php

namespace App\Tests\Service;

use App\Entity\Game;
use App\Enum\GameStatus;
use App\Enum\MiniGame;
use App\Service\GameException;
use App\Service\GameManager;
use App\Service\TeamNames;
use App\Tests\DatabaseTestCase;

class GameManagerTest extends DatabaseTestCase
{
    private GameManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = static::getContainer()->get(GameManager::class);
    }

    private function gameWithPlayers(int $count = 4): Game
    {
        $game = $this->manager->create('Soirée test');
        for ($i = 1; $i <= $count; ++$i) {
            $this->manager->join($game, 'Joueur'.$i);
        }

        return $game;
    }

    public function testCreateGeneratesAFiveCharacterCode(): void
    {
        $game = $this->manager->create('  Soirée   test ');

        self::assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{5}$/', $game->getCode());
        self::assertSame('Soirée test', $game->getName());
        self::assertSame(GameStatus::Lobby, $game->getStatus());
    }

    public function testCreateRejectsTooShortName(): void
    {
        $this->expectException(GameException::class);
        $this->manager->create('x');
    }

    public function testCreateRejectsOutOfRangeCapacity(): void
    {
        $this->expectException(GameException::class);
        $this->manager->create('Soirée test', Game::MAX_PLAYERS_LIMIT + 1);
    }

    public function testJoinRejectsDuplicateNamesCaseInsensitively(): void
    {
        $game = $this->manager->create('Soirée test');
        $this->manager->join($game, 'Alice');

        $this->expectException(GameException::class);
        $this->manager->join($game, 'aLICE');
    }

    public function testJoinStripsHtmlFromNames(): void
    {
        $game = $this->manager->create('Soirée test');
        $player = $this->manager->join($game, '<b>Bob</b>');

        self::assertSame('Bob', $player->getName());
    }

    public function testJoinRefusesWhenFull(): void
    {
        $game = $this->manager->create('Soirée test', 2);
        $this->manager->join($game, 'Alice');
        $this->manager->join($game, 'Bob');

        $this->expectException(GameException::class);
        $this->manager->join($game, 'Carole');
    }

    public function testTeamBuildingNeedsTwoPlayers(): void
    {
        $game = $this->gameWithPlayers(1);

        $this->expectException(GameException::class);
        $this->manager->startTeamBuilding($game);
    }

    public function testTeamBuildingSplitsPlayersEvenly(): void
    {
        $game = $this->gameWithPlayers(5);
        $this->manager->startTeamBuilding($game);

        self::assertSame(GameStatus::Teams, $game->getStatus());
        self::assertCount(2, $game->getTeams());
        $sizes = array_map(static fn ($t) => $t->getPlayers()->count(), $game->getTeams()->toArray());
        sort($sizes);
        self::assertSame([2, 3], $sizes);
        self::assertSame([], $game->getUnassignedPlayers());
    }

    public function testAtMostTwoReferees(): void
    {
        $game = $this->gameWithPlayers(4);
        $this->manager->startTeamBuilding($game);
        $players = $game->getPlayers()->toArray();
        $this->manager->toggleReferee($players[0]);
        $this->manager->toggleReferee($players[1]);

        $this->expectException(GameException::class);
        $this->manager->toggleReferee($players[2]);
    }

    public function testStartGameRequiresRefereeAndProgram(): void
    {
        $game = $this->gameWithPlayers(4);
        $this->manager->startTeamBuilding($game);
        $game->setProgram([]); // par défaut, le programme contient toutes les épreuves

        try {
            $this->manager->startGame($game);
            self::fail('Un arbitre est exigé.');
        } catch (GameException) {
        }

        $this->manager->toggleReferee($game->getPlayers()->first());
        try {
            $this->manager->startGame($game);
            self::fail('Un programme est exigé.');
        } catch (GameException) {
        }

        $this->manager->addToProgram($game, MiniGame::GobeletInfernal);
        $this->manager->startGame($game);
        self::assertSame(GameStatus::Naming, $game->getStatus());
    }

    public function testProgramEditing(): void
    {
        $game = $this->gameWithPlayers(2);
        $this->manager->startTeamBuilding($game);
        $game->setProgram([]);
        $this->manager->addToProgram($game, MiniGame::GobeletInfernal);
        $this->manager->addToProgram($game, MiniGame::MotInterdit);
        $this->manager->moveInProgram($game, 0, 1);
        self::assertSame([MiniGame::MotInterdit, MiniGame::GobeletInfernal], $game->getProgram());

        $this->manager->removeFromProgram($game, 0);
        self::assertSame([MiniGame::GobeletInfernal], $game->getProgram());
    }

    public function testVotingIsLimitedPerPlayerThenNamingStartsTheGame(): void
    {
        $game = $this->gameWithPlayers(4);
        $this->manager->startTeamBuilding($game);
        $this->manager->toggleReferee($game->getPlayers()->first());
        $this->manager->addToProgram($game, MiniGame::GobeletInfernal);
        $this->manager->startGame($game);

        $player = $game->getPlayers()->first();
        for ($i = 0; $i < TeamNames::VOTES_PER_PLAYER; ++$i) {
            $this->manager->toggleVote($player, $i);
        }
        try {
            $this->manager->toggleVote($player, TeamNames::VOTES_PER_PLAYER);
            self::fail('Trop de votes.');
        } catch (GameException) {
        }
        // Un second clic retire le vote.
        $this->manager->toggleVote($player, 0);
        self::assertCount(TeamNames::VOTES_PER_PLAYER - 1, $player->getVotes());

        $this->manager->finishNaming($game);
        self::assertSame(GameStatus::Playing, $game->getStatus());
        [$a, $b] = $game->getTeams()->toArray();
        self::assertNotSame($a->getName(), $b->getName());
        self::assertContains($a->getName(), TeamNames::ALL);
    }

    public function testPurgeKeepsFreshGamesAndRemovesStaleLobbies(): void
    {
        $fresh = $this->manager->create('Soirée fraîche');
        $stale = $this->manager->create('Soirée oubliée');
        $freshCode = $fresh->getCode();
        $staleCode = $stale->getCode();
        $this->backdate($stale, '-10 minutes');

        self::assertSame(1, $this->manager->purgeAbandoned());
        $this->em->clear();
        self::assertNotNull($this->em->getRepository(Game::class)->findOneBy(['code' => $freshCode]));
        self::assertNull($this->em->getRepository(Game::class)->findOneBy(['code' => $staleCode]));
    }

    public function testPurgeSparesStartedGamesForHours(): void
    {
        $game = $this->gameWithPlayers(2);
        $game->setStatus(GameStatus::Playing);
        $this->em->flush();
        $this->backdate($game, '-2 hours');

        self::assertSame(0, $this->manager->purgeAbandoned());

        $this->backdate($game, '-7 hours');
        self::assertSame(1, $this->manager->purgeAbandoned());
    }

    private function backdate(Game $game, string $modifier): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE game SET last_seen_at = :t WHERE id = :id',
            ['t' => (new \DateTimeImmutable($modifier))->format('Y-m-d H:i:s'), 'id' => $game->getId()],
        );
        $this->em->refresh($game);
    }
}
