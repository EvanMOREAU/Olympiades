<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Enum\MiniGame;
use App\Service\DubbingManager;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Tests\SchemaResetter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Doublage express côté téléphone : un joueur en lice reçoit sa scène et envoie son enregistrement. */
class DubbingPhoneTest extends WebTestCase
{
    private const AJAX = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    /** @return array{0: KernelBrowser, 1: Game, 2: EntityManagerInterface} partie en cours, « Zed » (connecté dans le navigateur) est en lice */
    private function startedGame(): array
    {
        $client = static::createClient();
        $client->disableReboot(); // base SQLite en mémoire : le noyau doit rester le même entre les requêtes
        $em = static::getContainer()->get(EntityManagerInterface::class);
        SchemaResetter::reset($em);
        $manager = static::getContainer()->get(GameManager::class);
        $game = $manager->create('Soirée test');

        $crawler = $client->request('GET', '/rejoindre/'.$game->getCode());
        $client->submit($crawler->filter('form')->first()->form(['name' => 'Zed']));
        $em->clear(); // la requête a vidé l'entity manager : on recharge la partie
        $game = $em->getRepository(Game::class)->find($game->getId());
        foreach (['A1', 'A2', 'B1'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->findFirst(static fn (int $k, $p) => 'A1' === $p->getName()));
        $game->setProgram([]);
        $manager->addToProgram($game, MiniGame::DoublageExpress);
        $manager->startGame($game);
        $manager->finishNaming($game);
        $rounds = static::getContainer()->get(RoundManager::class);
        $rounds->start($rounds->prepare($game, 5, 10));

        return [$client, $game, $em];
    }

    /** Ferme la partie (supprime aussi les enregistrements) : la requête précédente a détaché l'entité, on la recharge. */
    private function closeGame(EntityManagerInterface $em, Game $game): void
    {
        $em->clear();
        static::getContainer()->get(GameManager::class)->close($em->getRepository(Game::class)->find($game->getId()));
    }

    private function audio(string $mime = 'audio/webm;codecs=opus'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dub');
        file_put_contents($path, str_repeat('x', 3000));

        return new UploadedFile($path, 'doublage.webm', $mime, null, true);
    }

    public function testPlayerGetsASceneThenUploadsTheRecording(): void
    {
        [$client, $game, $em] = $this->startedGame();
        $url = '/j/'.$game->getCode().'/doublage';

        $client->request('POST', $url.'/scene', ['keep' => '1'], [], self::AJAX);
        self::assertResponseIsSuccessful();
        $first = json_decode($client->getResponse()->getContent(), true);
        self::assertTrue($first['ok']);
        self::assertStringStartsWith('/video_epreuves/', $first['video']['src']);

        // « keep » : la même scène revient tant que le joueur n'en redemande pas une autre.
        $client->request('POST', $url.'/scene', ['keep' => '1'], [], self::AJAX);
        self::assertSame($first['video']['id'], json_decode($client->getResponse()->getContent(), true)['video']['id']);

        $client->request('POST', $url.'/enregistrer', [], ['audio' => $this->audio()], self::AJAX);
        self::assertResponseIsSuccessful();

        $em->clear();
        $game = $em->getRepository(Game::class)->find($game->getId());
        $zed = $game->getPlayers()->findFirst(static fn (int $k, $p) => 'Zed' === $p->getName());
        self::assertNotNull(static::getContainer()->get(DubbingManager::class)->takeFile($game->getCurrentRound(), $zed));

        // Le panneau du joueur montre que c'est fait.
        $client->request('GET', '/j/'.$game->getCode().'/panneau');
        self::assertSelectorTextContains('.dubphone__title', 'enregistré');

        $this->closeGame($em, $game);
    }

    public function testRecordingNeedsTheAjaxHeaderAndAnAudioFile(): void
    {
        [$client, $game, $em] = $this->startedGame();
        $url = '/j/'.$game->getCode().'/doublage';

        $client->request('POST', $url.'/scene');
        self::assertResponseStatusCodeSame(400);

        $client->request('POST', $url.'/scene', ['keep' => '1'], [], self::AJAX);
        $client->request('POST', $url.'/enregistrer', [], [], self::AJAX);
        self::assertResponseStatusCodeSame(422);

        $client->request('POST', $url.'/enregistrer', [], ['audio' => $this->audio('text/html')], self::AJAX);
        self::assertResponseStatusCodeSame(422);

        $this->closeGame($em, $game);
    }

    public function testOnlyARefereeCanDriveTheProjection(): void
    {
        [$client, $game, $em] = $this->startedGame();

        $client->request('POST', '/j/'.$game->getCode().'/arbitre/projection', ['op' => 'start'], [], self::AJAX);

        self::assertResponseStatusCodeSame(403); // « Zed » est un simple joueur
        $this->closeGame($em, $game);
    }

    public function testSomeoneOutsideTheGameCannotRecord(): void
    {
        [$stranger, $game, $em] = $this->startedGame();
        $stranger->getCookieJar()->clear(); // plus de session : le navigateur n'est plus « Zed »

        $stranger->request('POST', '/j/'.$game->getCode().'/doublage/scene', ['keep' => '1'], [], self::AJAX);
        self::assertResponseStatusCodeSame(403);

        $this->closeGame($em, $game);
    }
}
