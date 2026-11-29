<?php

namespace App\Tests\Service;

use App\Entity\Game;
use App\Entity\Round;
use App\Enum\MiniGame;
use App\Service\DubbingManager;
use App\Service\GameException;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Tests\DatabaseTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class DubbingManagerTest extends DatabaseTestCase
{
    private DubbingManager $dubbing;
    private RoundManager $rounds;
    /** @var list<string> */
    private array $tmp = [];
    /** @var list<Game> */
    private array $games = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dubbing = static::getContainer()->get(DubbingManager::class);
        $this->rounds = static::getContainer()->get(RoundManager::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $file) {
            @unlink($file);
        }
        foreach ($this->games as $game) {
            $this->dubbing->purge($game); // les enregistrements des tests ne doivent pas rester dans var/
        }
        parent::tearDown();
    }

    private function playingRound(): Round
    {
        $manager = static::getContainer()->get(GameManager::class);
        $game = $this->games[] = $manager->create('Soirée test');
        foreach (['A1', 'A2', 'B1', 'B2', 'C1'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->first());
        $game->setProgram([]);
        $manager->addToProgram($game, MiniGame::DoublageExpress);
        $manager->startGame($game);
        $manager->finishNaming($game);
        $round = $this->rounds->prepare($game, 2, 10);
        $this->rounds->start($round);

        return $round;
    }

    private function audio(string $mime = 'audio/webm;codecs=opus', int $size = 2000): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dub');
        file_put_contents($path, str_repeat('x', $size));
        $this->tmp[] = $path;

        return new UploadedFile($path, 'doublage.webm', $mime, null, true);
    }

    public function testVideosListsTheMp4Files(): void
    {
        $videos = $this->dubbing->videos();

        self::assertGreaterThanOrEqual(7, \count($videos));
        foreach ($videos as $video) {
            self::assertStringStartsWith('/video_epreuves/', $video['src']);
            self::assertStringNotContainsString('[', $video['label']);
            self::assertFileExists(\dirname(__DIR__, 2).'/public/video_epreuves/'.$video['id']);
        }
    }

    public function testAssignPicksDistinctRandomScenesThenKeepsTheChosenOne(): void
    {
        $round = $this->playingRound();
        $players = array_map(static fn ($p) => $p->getPlayer(), $round->getParticipants()->toArray());

        $seen = [];
        foreach (\array_slice($players, 0, 4) as $player) {
            $seen[] = $this->dubbing->assignVideo($round, $player, null)['id'];
        }
        self::assertCount(4, array_unique($seen), 'Tant qu\'il reste des scènes, chaque joueur en a une différente.');

        $chosen = $this->dubbing->videos()[0];
        $video = $this->dubbing->assignVideo($round, $players[0], $chosen['id']);
        self::assertSame($chosen['id'], $video['id']);
        self::assertSame($chosen['id'], $round->getDub()['videos'][$players[0]->getId()]);
    }

    public function testAssignRejectsUnknownScenesAndOutsiders(): void
    {
        $round = $this->playingRound();
        $in = $round->getParticipants()->first()->getPlayer();

        try {
            $this->dubbing->assignVideo($round, $in, '../../etc/passwd');
            self::fail('Une scène inconnue doit être refusée.');
        } catch (GameException) {
            self::addToAssertionCount(1);
        }

        $outsider = $round->getBench($round->getParticipants()->first()->getTeam())[0] ?? null;
        if (null !== $outsider) {
            $this->expectException(GameException::class);
            $this->dubbing->assignVideo($round, $outsider, null);
        }
    }

    public function testStoreKeepsTheRecordingAndReplacesItOnRedo(): void
    {
        $round = $this->playingRound();
        $player = $round->getParticipants()->first()->getPlayer();
        $this->dubbing->assignVideo($round, $player, null);

        $this->dubbing->store($round, $player, $this->audio());
        $first = $this->dubbing->takeFile($round, $player);
        self::assertNotNull($first);
        self::assertSame('audio/webm', $first['mime']);
        self::assertFileExists($first['path']);

        sleep(1); // le nom du fichier contient l'heure : un second enregistrement a un autre nom
        $this->dubbing->store($round, $player, $this->audio());
        $second = $this->dubbing->takeFile($round, $player);
        self::assertFileDoesNotExist($first['path'], 'L\'ancien enregistrement est supprimé.');
        self::assertFileExists($second['path']);

        $this->dubbing->clear($round, $player);
        self::assertNull($this->dubbing->takeFile($round, $player));
        self::assertFileDoesNotExist($second['path']);
    }

    public function testStoreValidatesTheUpload(): void
    {
        $round = $this->playingRound();
        $player = $round->getParticipants()->first()->getPlayer();

        try {
            $this->dubbing->store($round, $player, $this->audio());
            self::fail('Il faut d\'abord choisir une scène.');
        } catch (GameException) {
            self::addToAssertionCount(1);
        }

        $this->dubbing->assignVideo($round, $player, null);
        try {
            $this->dubbing->store($round, $player, $this->audio('text/html'));
            self::fail('Seuls les formats audio sont acceptés.');
        } catch (GameException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(GameException::class);
        $this->dubbing->store($round, $player, $this->audio('audio/webm', DubbingManager::MAX_BYTES + 1));
    }

    public function testPlaylistAlternatesTeamsAndSkipsMissingTakes(): void
    {
        $round = $this->playingRound();
        [$a, $b] = $round->getGame()->getTeams()->toArray();
        [$a1, $a2] = array_map(static fn ($p) => $p->getPlayer(), $round->getLineup($a));
        [$b1] = array_map(static fn ($p) => $p->getPlayer(), $round->getLineup($b));

        foreach ([$a1, $a2, $b1] as $player) {
            $this->dubbing->assignVideo($round, $player, null);
            $this->dubbing->store($round, $player, $this->audio());
        }

        $names = array_column($this->dubbing->playlist($round), 'name');
        self::assertSame([$a1->getName(), $b1->getName(), $a2->getName()], $names);
    }

    public function testClosingTheGameDeletesTheRecordings(): void
    {
        $round = $this->playingRound();
        $game = $round->getGame();
        $player = $round->getParticipants()->first()->getPlayer();
        $this->dubbing->assignVideo($round, $player, null);
        $this->dubbing->store($round, $player, $this->audio());
        $path = $this->dubbing->takeFile($round, $player)['path'];

        static::getContainer()->get(GameManager::class)->close($game);

        self::assertFileDoesNotExist($path);
    }

    public function testOnlyTheDubbingRoundAcceptsRecordings(): void
    {
        $manager = static::getContainer()->get(GameManager::class);
        $game = $this->games[] = $manager->create('Soirée test');
        foreach (['A1', 'A2', 'B1', 'B2'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->first());
        $game->setProgram([]);
        $manager->addToProgram($game, MiniGame::MotInterdit);
        $manager->startGame($game);
        $manager->finishNaming($game);
        $round = $this->rounds->prepare($game, 1, 10);
        $this->rounds->start($round);

        $this->expectException(GameException::class);
        $this->dubbing->assignVideo($round, $round->getParticipants()->first()->getPlayer(), null);
    }
}
