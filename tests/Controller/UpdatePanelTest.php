<?php

namespace App\Tests\Controller;

use App\Tests\SchemaResetter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Panel de mise à jour : accès protégé par mot de passe (celui de .env.test), jetons CSRF, mode maintenance. */
class UpdatePanelTest extends WebTestCase
{
    private const PASSWORD = 'mot-de-passe-de-test';
    private const AJAX = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    /** Base SQLite en mémoire : le noyau doit rester le même entre les requêtes. */
    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        SchemaResetter::reset(static::getContainer()->get(EntityManagerInterface::class));
        static::getContainer()->get('limiter.update_login')->create('127.0.0.1')->reset(); // compteur de tentatives à zéro

        return $client;
    }

    private function login(KernelBrowser $client, string $password = self::PASSWORD): void
    {
        $crawler = $client->request('GET', '/admin/mise-a-jour');
        $client->submit($crawler->selectButton('Se connecter')->form(['password' => $password]));
    }

    public function testPanelAsksForThePassword(): void
    {
        $client = $this->client();

        $client->request('GET', '/admin/mise-a-jour');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[type="password"]');
        self::assertSelectorNotExists('[data-controller="updater"]');
    }

    public function testWrongPasswordIsRefusedAndRightOneOpensThePanel(): void
    {
        $client = $this->client();

        $this->login($client, 'mauvais-mot-de-passe');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.upd-error', 'incorrect');

        $this->login($client);
        self::assertResponseRedirects('/admin/mise-a-jour');
        $client->followRedirect();
        self::assertSelectorExists('[data-controller="updater"]');
        self::assertSelectorExists('[data-updater-csrf-value]');
    }

    public function testLoginIsRateLimited(): void
    {
        $client = $this->client();

        for ($i = 0; $i < 5; ++$i) {
            $this->login($client, 'mauvais-mot-de-passe');
        }
        // Même avec le bon mot de passe : la limite de tentatives est atteinte.
        $this->login($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.upd-error', 'Trop de tentatives');
    }

    public function testActionsRequireLoginAndCsrfToken(): void
    {
        $client = $this->client();

        foreach (['/verifier', '/lancer'] as $path) {
            $client->request('POST', '/admin/mise-a-jour'.$path, [], [], self::AJAX);
            self::assertResponseStatusCodeSame(401, $path.' sans connexion');
        }
        $client->request('GET', '/admin/mise-a-jour/etat', [], [], self::AJAX);
        self::assertResponseStatusCodeSame(401);

        $this->login($client);
        $client->request('POST', '/admin/mise-a-jour/lancer', [], [], self::AJAX);
        self::assertResponseStatusCodeSame(403, 'connecté mais sans jeton CSRF');
        $client->request('POST', '/admin/mise-a-jour/lancer');
        self::assertResponseStatusCodeSame(403, 'sans l\'en-tête AJAX');
    }

    public function testStateEndpointReportsTheLastRun(): void
    {
        $client = $this->client();
        $this->login($client);

        $client->request('GET', '/admin/mise-a-jour/etat', [], [], self::AJAX);

        self::assertResponseIsSuccessful();
        $json = json_decode($client->getResponse()->getContent(), true);
        self::assertTrue($json['ok']);
        self::assertArrayHasKey('state', $json['run']);
    }

    public function testVisitorsGetA503DuringMaintenanceButNotThePanel(): void
    {
        $dir = \dirname(__DIR__, 2).'/var/update';
        @mkdir($dir, 0777, true);
        $flag = $dir.'/maintenance.json';
        file_put_contents($flag, json_encode(['since' => time()]));

        try {
            $client = $this->client();
            $client->request('GET', '/');
            self::assertResponseStatusCodeSame(503);
            self::assertResponseHeaderSame('Retry-After', '30');

            $client->request('GET', '/admin/mise-a-jour');
            self::assertResponseIsSuccessful();
        } finally {
            @unlink($flag);
        }

        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
    }

    public function testStaleMaintenanceFlagIsIgnored(): void
    {
        $dir = \dirname(__DIR__, 2).'/var/update';
        @mkdir($dir, 0777, true);
        $flag = $dir.'/maintenance.json';
        file_put_contents($flag, json_encode(['since' => time() - 7200])); // mise à jour plantée il y a 2 h

        try {
            $client = $this->client();
            $client->request('GET', '/');
            self::assertResponseIsSuccessful();
        } finally {
            @unlink($flag);
        }
    }
}
