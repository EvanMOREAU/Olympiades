<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Service\GameManager;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\SchemaResetter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PagesTest extends WebTestCase
{
    private function resetSchema(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        SchemaResetter::reset($em);

        return $em;
    }

    public function testHomePageLoads(): void
    {
        $client = static::createClient();
        $client->disableReboot(); // base SQLite en mémoire : le noyau doit rester le même entre les requêtes
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/partie/nouvelle"]');
    }

    public function testCreatingAGameRedirectsToTheHostScreen(): void
    {
        $client = static::createClient();
        $client->disableReboot(); // base SQLite en mémoire : le noyau doit rester le même entre les requêtes
        $em = $this->resetSchema();

        $crawler = $client->request('GET', '/partie/nouvelle');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('main form, form')->first()->form());

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        $game = $em->getRepository(Game::class)->findOneBy([]);
        self::assertNotNull($game);
        self::assertStringContainsString($game->getCode(), $client->getRequest()->getUri());
    }

    public function testPlayerCanJoinWithTheGameCode(): void
    {
        $client = static::createClient();
        $client->disableReboot(); // base SQLite en mémoire : le noyau doit rester le même entre les requêtes
        $em = $this->resetSchema();
        $game = static::getContainer()->get(GameManager::class)->create('Soirée test');

        $crawler = $client->request('GET', '/rejoindre/'.$game->getCode());
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->first()->form(['name' => 'Alice']));

        self::assertResponseRedirects('/j/'.$game->getCode());
        $em->clear();
        self::assertCount(1, $em->getRepository(Game::class)->find($game->getId())->getPlayers());
    }

    public function testHostScreenIsDeniedWithoutAdminSession(): void
    {
        $client = static::createClient();
        $client->disableReboot(); // base SQLite en mémoire : le noyau doit rester le même entre les requêtes
        $this->resetSchema();
        $game = static::getContainer()->get(GameManager::class)->create('Soirée test');

        $client->request('GET', '/partie/'.$game->getCode().'/ecran');

        self::assertResponseStatusCodeSame(403);
    }

    public function testPlayerPanelOnlyRendersWhenTheVersionMoved(): void
    {
        $client = static::createClient();
        $client->disableReboot(); // base SQLite en mémoire : le noyau doit rester le même entre les requêtes
        $em = $this->resetSchema();
        $manager = static::getContainer()->get(GameManager::class);
        $game = $manager->create('Soirée test');

        $crawler = $client->request('GET', '/rejoindre/'.$game->getCode());
        $client->submit($crawler->filter('form')->first()->form(['name' => 'Alice']));
        $client->request('GET', '/j/'.$game->getCode());
        self::assertResponseIsSuccessful();
        $em->clear();
        $game = $em->getRepository(Game::class)->find($game->getId());

        // La page rendue annonce la version qu'elle affiche : le premier tour de polling peut ainsi la comparer.
        self::assertSelectorExists(\sprintf('[data-poll-version-value="%d"]', $game->getVersion()));

        $client->request('GET', '/j/'.$game->getCode().'/panneau?v='.$game->getVersion());
        self::assertResponseStatusCodeSame(204);

        $before = $game->getVersion();
        $em->clear();
        $manager->join($em->getRepository(Game::class)->find($game->getId()), 'Bob');
        $em->clear();
        $game = $em->getRepository(Game::class)->find($game->getId());
        self::assertGreaterThan($before, $game->getVersion());

        $client->request('GET', '/j/'.$game->getCode().'/panneau?v='.$before);
        self::assertResponseIsSuccessful();
        self::assertSame((string) $game->getVersion(), $client->getResponse()->headers->get('X-Game-Version'));
        // Sans numéro (resynchronisation complète) : toujours le contenu complet.
        $client->request('GET', '/j/'.$game->getCode().'/panneau');
        self::assertResponseIsSuccessful();
    }

    public function testVersionNeverRepeatsEvenFromAStaleSnapshot(): void
    {
        $game = new Game('ABCDE', 'Test', 'token');
        $seen = [];
        for ($i = 0; $i < 50; ++$i) {
            $seen[$game->bumpVersion()->getVersion()] = true;
        }
        self::assertCount(50, $seen);

        // Deux requêtes parties du même état ne peuvent pas aboutir au même numéro.
        $a = (new Game('ABCDE', 'Test', 'token'))->bumpVersion()->getVersion();
        usleep(2000);
        $b = (new Game('ABCDE', 'Test', 'token'))->bumpVersion()->getVersion();
        self::assertNotSame($a, $b);
    }
}
