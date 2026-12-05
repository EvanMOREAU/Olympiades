<?php

namespace App\Tests\Service;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Round;
use App\Entity\Team;
use App\Enum\MiniGame;
use App\Enum\RoundStatus;
use App\Service\BlindTestManager;
use App\Service\GameException;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Tests\DatabaseTestCase;

class BlindTestManagerTest extends DatabaseTestCase
{
    private const DIR = __DIR__.'/../../public/blind_test';
    /** Titres de test bien distincts (la reconnaissance tolère une faute de frappe : ils ne doivent pas se ressembler). */
    private const WORDS = ['Girafe', 'Tournesol', 'Kangourou', 'Bibliothèque', 'Volcan', 'Hirondelle', 'Marmelade', 'Pyramide', 'Escargot', 'Tambourin',
        'Crocodile', 'Lampadaire', 'Framboise', 'Gondolier', 'Ouragan', 'Pingouin', 'Scaphandre', 'Trompette', 'Mandarine', 'Hélicoptère',
        'Cactus', 'Boussole', 'Accordéon', 'Zeppelin', 'Iceberg', 'Papillon', 'Baobab', 'Chocolatine', 'Squelette', 'Dromadaire'];

    private BlindTestManager $blind;
    private RoundManager $rounds;
    /** @var list<string> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->blind = static::getContainer()->get(BlindTestManager::class);
        $this->rounds = static::getContainer()->get(RoundManager::class);
        // 30 faux extraits (les vrais fichiers sont ajoutés à la main dans public/blind_test).
        foreach (self::WORDS as $i => $word) {
            $path = self::DIR.'/zz-test '.strrev(strtolower(self::WORDS[29 - $i])).' - '.$word.'.mp3';
            if (!is_file($path)) {
                file_put_contents($path, 'x');
                $this->created[] = $path;
            }
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function playingRound(): Round
    {
        $manager = static::getContainer()->get(GameManager::class);
        $game = $manager->create('Soirée test');
        foreach (['A1', 'A2', 'A3', 'B1', 'B2', 'B3'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->first());
        $game->setProgram([]);
        $manager->addToProgram($game, MiniGame::BlindTest);
        $manager->startGame($game);
        $manager->finishNaming($game);
        $round = $this->rounds->prepare($game, MiniGame::BlindTest->defaultPerTeam(), 10);
        $this->rounds->start($round);

        return $round;
    }

    /** @return array{0: Team, 1: Team} */
    private function teams(Round $round): array
    {
        $teams = $round->getGame()->getTeams()->toArray();

        return [$teams[0], $teams[1]];
    }

    private function firstPlayer(Round $round, Team $team): Player
    {
        return $round->getLineup($team)[0]->getPlayer();
    }

    /** Écoute complète d'une manche, comme le ferait l'écran. */
    private function listenAll(Round $round): void
    {
        for ($i = 0; $i < BlindTestManager::TRACKS_PER_MANCHE; ++$i) {
            $this->blind->listenNext($round, $i);
        }
    }

    /** @return list<array{title: string, artist: string}> extraits de la manche en cours */
    private function currentTracks(Round $round): array
    {
        $blind = $round->getBlind();
        $manche = $blind['manches'][\count($blind['manches']) - 1];

        return array_map(fn (string $id) => $this->blind->findTrack($id), $manche['tracks']);
    }

    /** Joue une manche où l'équipe $winner donne $good titres (1 point chacun) et l'autre $bad artistes. */
    private function playManche(Round $round, Team $winner, int $good, int $bad): void
    {
        $this->blind->startManche($round);
        $this->listenAll($round);
        $tracks = $this->currentTracks($round);
        [$a, $b] = $this->teams($round);
        $loser = $winner === $a ? $b : $a;
        $this->blind->submitAnswers($round, $this->firstPlayer($round, $winner), implode("\n", array_column(\array_slice($tracks, 0, $good), 'title')));
        $this->blind->submitAnswers($round, $this->firstPlayer($round, $loser), implode("\n", array_map(static fn (array $t) => $t['artists'][0], \array_slice($tracks, 0, $bad))));
        $this->blind->startReveal($round);
        for ($i = 0; $i < \count($tracks); ++$i) {
            $this->blind->revealNext($round);
        }
    }

    public function testEveryPlayerOfBothTeamsPlays(): void
    {
        $round = $this->playingRound();
        [$a, $b] = $this->teams($round);

        self::assertCount($a->getPlayers()->count(), $round->getLineup($a));
        self::assertCount($b->getPlayers()->count(), $round->getLineup($b));
    }

    public function testTracksAreParsedFromFileNames(): void
    {
        $track = $this->blind->findTrack('zz-test enigariom - Girafe.mp3') ?? $this->blind->findTrack('zz-test eriadamord - Girafe.mp3');

        self::assertNotNull($track);
        self::assertSame('zz-test eriadamord', $track['artist']);
        self::assertSame('Girafe', $track['title']);
        self::assertStringStartsWith('/blind_test/', $track['src']);
    }

    public function testAMancheGoesThroughListeningRecallAndReveal(): void
    {
        $round = $this->playingRound();
        [$a] = $this->teams($round);
        $this->blind->startManche($round);

        $view = $this->blind->view($round);
        self::assertSame('listen', $view['manche']['phase']);
        self::assertCount(10, $view['tracks']);
        self::assertArrayNotHasKey('title', $view['tracks'][0], 'Aucun titre ne doit fuiter avant la révélation.');

        try {
            $this->blind->submitAnswers($round, $this->firstPlayer($round, $a), 'trop tôt');
            self::fail('Écrire pendant l\'écoute doit être refusé.');
        } catch (GameException) {
        }

        $this->blind->listenNext($round, 0);
        $this->blind->listenNext($round, 0); // appel en double de l'écran : ignoré
        self::assertSame(1, $this->blind->view($round)['manche']['index']);

        $this->blind->stopListening($round);
        self::assertSame('recall', $this->blind->view($round)['manche']['phase']);

        $this->blind->submitAnswers($round, $this->firstPlayer($round, $a), "  une\n\n deux  ");
        self::assertSame(['une', 'deux'], $this->blind->view($round)['answers'][$this->firstPlayer($round, $a)->getId()]);

        $this->blind->startReveal($round);
        $view = $this->blind->view($round);
        self::assertSame('reveal', $view['manche']['phase']);
        self::assertArrayHasKey('title', $view['tracks'][0]);
        self::assertArrayNotHasKey('title', $view['tracks'][1]);
    }

    public function testAnswersAreMatchedAutomaticallyAndRefereeCanCorrect(): void
    {
        $round = $this->playingRound();
        [$a, $b] = $this->teams($round);
        $this->blind->startManche($round);
        $this->listenAll($round);
        $tracks = $this->currentTracks($round);

        // Une faute de frappe et sans accent pour l'équipe A, rien pour l'équipe B.
        $guess = mb_substr($tracks[0]['title'], 0, -1); // une lettre oubliée
        $this->blind->submitAnswers($round, $this->firstPlayer($round, $a), $guess);
        $this->blind->startReveal($round);

        $first = $this->blind->view($round)['tracks'][0];
        self::assertTrue($first['found'][$a->getId()]['t']);
        self::assertFalse($first['found'][$b->getId()]['t']);
        self::assertSame(1, $first['points'][$a->getId()]);

        $this->blind->mark($round, $b, 0, 'a0', true);
        $first = $this->blind->view($round)['tracks'][0];
        self::assertTrue($first['found'][$b->getId()]['a0']);
        self::assertTrue($first['corrected'][$b->getId()]['a0']);
        self::assertSame(1, $first['points'][$b->getId()]);

        $this->expectException(GameException::class);
        $this->blind->mark($round, $b, 5, 't', true); // pas encore révélée
    }

    public function testTheTeamThatRemembersMoreWinsTheMancheAndExtractsNeverRepeat(): void
    {
        $round = $this->playingRound();
        [$a, $b] = $this->teams($round);
        $this->playManche($round, $a, 4, 2);

        $view = $this->blind->view($round);
        self::assertSame('done', $view['manche']['phase']);
        self::assertSame(1, $view['wins'][$a->getId()]);
        self::assertSame(['n' => 1, 'winner' => $a->getId(), 'points' => [(string) $a->getId() => 4, (string) $b->getId() => 2], 'bonus' => false], $view['history'][0]);
        self::assertSame(1, $round->getMiniScore($a));

        $first = $round->getBlind()['manches'][0]['tracks'];
        $this->blind->startManche($round);
        self::assertSame([], array_intersect($first, $round->getBlind()['manches'][1]['tracks']));
    }

    public function testThirdMancheIsABonusOnceTheWinnerIsKnown(): void
    {
        $round = $this->playingRound();
        [$a, $b] = $this->teams($round);
        $this->playManche($round, $a, 5, 1);
        $this->playManche($round, $a, 3, 2);

        self::assertTrue($this->blind->view($round)['next_is_bonus']);
        $this->playManche($round, $b, 6, 1);
        self::assertTrue($this->blind->view($round)['over']);
        self::assertSame(2, $round->getMiniScore($a));
        self::assertSame(0, $round->getMiniScore($b), 'La manche bonus ne compte pas dans les manches gagnées.');

        $this->expectExceptionObject(new GameException('Toutes les manches ont été jouées.'));
        try {
            $this->blind->startManche($round);
        } finally {
            $scoreA = $a->getScore();
            $scoreB = $b->getScore();
            $this->rounds->finish($round);
            self::assertSame(RoundStatus::Finished, $round->getStatus());
            self::assertSame($a, $round->getWinner());
            self::assertSame($scoreA + 10, $a->getScore());
            self::assertSame($scoreB + 5, $b->getScore(), 'Points bonus : moitié des points d\'équipe en jeu.');
        }
    }

    public function testNumberOfManchesCanOnlyChangeBeforeTheFirstOne(): void
    {
        $round = $this->playingRound();
        $this->blind->setMax($round, 1);
        self::assertSame(1, $round->getBlind()['max']);
        [$a] = $this->teams($round);
        $this->playManche($round, $a, 2, 1);
        self::assertTrue($this->blind->view($round)['over']);
        self::assertFalse($this->blind->view($round)['next_is_bonus']);

        $this->expectException(GameException::class);
        $this->blind->setMax($round, 3);
    }

    public function testManualScoreAdjustmentsAreRefused(): void
    {
        $round = $this->playingRound();
        [$a] = $this->teams($round);

        $this->expectException(GameException::class);
        $this->rounds->adjust($round, $a, 1);
    }

    public function testTitleAndEachArtistAreWorthOnePoint(): void
    {
        $id = 'zz-test Alpha Romeo, Bravo Charlie et Delta Echo - Foxtrot Tango.mp3';
        file_put_contents(self::DIR.'/'.$id, 'x');
        $this->created[] = self::DIR.'/'.$id;
        $round = $this->playingRound();
        [$a, $b] = $this->teams($round);
        $this->blind->startManche($round);
        $state = $round->getState();
        $state['blind']['manches'][0]['tracks'][0] = $id;
        $round->setState($state);
        $this->em->flush();
        $this->listenAll($round);

        // Équipe A : tout, réparti entre deux joueurs (le titre donné deux fois ne compte qu'une fois).
        $this->blind->submitAnswers($round, $round->getLineup($a)[0]->getPlayer(), "Delta Echo - Foxtrot Tango\nRomeo");
        $this->blind->submitAnswers($round, $round->getLineup($a)[1]->getPlayer(), "foxtrot tango par Bravo Charlie");
        // Équipe B : le titre seulement.
        $this->blind->submitAnswers($round, $round->getLineup($b)[0]->getPlayer(), 'Foxtrott Tango');
        $this->blind->startReveal($round);

        $track = $this->blind->view($round)['tracks'][0];
        self::assertSame(4, $track['max']);
        self::assertSame(['t', 'a0', 'a1', 'a2'], array_column($track['parts'], 'key'));
        self::assertSame(4, $track['points'][$a->getId()]);
        self::assertSame(1, $track['points'][$b->getId()]);
        self::assertCount(2, $track['finders'][$a->getId()]['t']);

        $this->blind->mark($round, $b, 0, 'a1', true);
        $this->blind->mark($round, $a, 0, 't', false);
        $view = $this->blind->view($round);
        self::assertSame(3, $view['tracks'][0]['points'][$a->getId()]);
        self::assertSame(2, $view['tracks'][0]['points'][$b->getId()]);
        self::assertSame(3, $view['score'][$a->getId()]);

        $this->expectException(GameException::class);
        $this->blind->mark($round, $a, 0, 'a3', true); // pas de 4e artiste
    }

    public function testArtistsAreSplitFromTheFileName(): void
    {
        self::assertSame(['Gala', 'Molella', 'Phil Jay'], BlindTestManager::splitArtists('Gala, Molella et Phil Jay'));
        self::assertSame(['Mark Ronson', 'Bruno Mars'], BlindTestManager::splitArtists('Mark Ronson feat. Bruno Mars'));
        self::assertSame(['Beyoncé', 'JAY-Z'], BlindTestManager::splitArtists('Beyoncé & JAY-Z'));
        self::assertSame(['Ray Parker Jr.'], BlindTestManager::splitArtists('Ray Parker Jr.'));
        self::assertSame(['Jean-Jacques Goldman'], BlindTestManager::splitArtists('Jean-Jacques Goldman'));
    }

    public function testEachPartOfAnAnswerIsRecognised(): void
    {
        $track = ['title' => 'Uptown Funk', 'artist' => 'Mark Ronson et Bruno Mars'];

        self::assertSame(['t', 'a0', 'a1'], BlindTestManager::partsFound('Uptown Funk - Mark Ronson, Bruno Mars', $track));
        self::assertSame(['t', 'a1'], BlindTestManager::partsFound('uptown funk de bruno mars', $track));
        self::assertSame(['a1'], BlindTestManager::partsFound('Mars', $track), 'Le nom de famille seul suffit.');
        self::assertSame(['a0'], BlindTestManager::partsFound('Mark Ronson', $track));
        self::assertSame([], BlindTestManager::partsFound('Bruno', $track));
        self::assertSame(['a0'], BlindTestManager::partsFound('Goldman', ['title' => 'Je te donne', 'artist' => 'Jean-Jacques Goldman et Michael Jones']));
        self::assertSame(['t'], BlindTestManager::partsFound('Libérée délivrée', ['title' => 'Libérée, délivrée', 'artist' => 'Anaïs Delva']));
    }

    public function testMatching(): void
    {
        $track = ['title' => 'Alors on danse (feat. Quelqu\'un)', 'artist' => 'Stromae'];

        self::assertTrue(BlindTestManager::matches('alors on danse', $track));
        self::assertTrue(BlindTestManager::matches('STROMAE', $track));
        self::assertTrue(BlindTestManager::matches('Stromae - Alors on danse', $track));
        self::assertTrue(BlindTestManager::matches('Alor on dance', $track));
        self::assertFalse(BlindTestManager::matches('danse', $track));
        self::assertFalse(BlindTestManager::matches('Céline Dion', $track));
        self::assertTrue(BlindTestManager::matches('Les lacs du Connemara', ['title' => 'Les Lacs du Connemara', 'artist' => 'Michel Sardou']));
        self::assertTrue(BlindTestManager::matches('lacs du connemara', ['title' => 'Les Lacs du Connemara', 'artist' => 'Michel Sardou']));
    }
}
