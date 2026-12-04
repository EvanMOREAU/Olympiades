<?php

namespace App\Tests\Service;

use App\Entity\Round;
use App\Enum\MiniGame;
use App\Service\BopItManager;
use App\Service\GameException;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Tests\DatabaseTestCase;

class BopItManagerTest extends DatabaseTestCase
{
    private BopItManager $bop;
    private RoundManager $rounds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bop = static::getContainer()->get(BopItManager::class);
        $this->rounds = static::getContainer()->get(RoundManager::class);
    }

    private function playingRound(): Round
    {
        $manager = static::getContainer()->get(GameManager::class);
        $game = $manager->create('Soirée test');
        foreach (['A1', 'A2', 'B1', 'B2', 'C1'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->first());
        $game->setProgram([]);
        $manager->addToProgram($game, MiniGame::BopIt);
        $manager->startGame($game);
        $manager->finishNaming($game);
        $round = $this->rounds->prepare($game, 2, 10);
        $this->rounds->start($round);

        return $round;
    }

    public function testEveryBopItChallengeHasAMultiplier(): void
    {
        self::assertNotEmpty(MiniGame::BopIt->challenges());
        foreach (MiniGame::BopIt->challenges() as $challenge) {
            self::assertNotSame('', $challenge['label']);
            self::assertContains($challenge['mult'], [1, 2, 3]);
        }
    }

    public function testTeamsAlternateAndScoresAreMultiplied(): void
    {
        $round = $this->playingRound();
        $order = $this->bop->order($round);
        self::assertCount(4, $order);
        self::assertNotSame($order[0]->getTeam(), $order[1]->getTeam(), 'Les équipes passent à tour de rôle.');
        self::assertSame($order[0]->getTeam(), $order[2]->getTeam());

        $first = $this->bop->current($round);
        $challenge = $this->bop->draw($round);
        $this->bop->score($round, 12);

        self::assertSame(12 * $challenge['mult'], $round->getMiniScore($first->getTeam()));
        self::assertSame($order[1], $this->bop->current($round));
        self::assertNull($round->getBopIt()['challenge'], 'Le défi est à retirer pour le joueur suivant.');
        self::assertSame(12 * $challenge['mult'], $this->bop->view($round)['best']['points']);
    }

    public function testAChallengeIsNeededBeforeScoring(): void
    {
        $round = $this->playingRound();

        $this->expectException(GameException::class);
        $this->bop->score($round, 5);
    }

    public function testSkippingMovesOnAndLapsComeBackToTheFirstPlayer(): void
    {
        $round = $this->playingRound();
        $order = $this->bop->order($round);
        foreach ($order as $ignored) {
            $this->bop->skip($round);
        }

        self::assertSame($order[0], $this->bop->current($round));
        self::assertSame(2, $this->bop->view($round)['lap']);
    }

    public function testTheTeamWithMorePointsWins(): void
    {
        $round = $this->playingRound();
        $winner = $this->bop->current($round)->getTeam();
        $this->bop->draw($round);
        $this->bop->score($round, 30);
        $this->bop->draw($round);
        $this->bop->score($round, 1);
        $this->rounds->finish($round);

        self::assertSame($winner, $round->getWinner());
    }
}
