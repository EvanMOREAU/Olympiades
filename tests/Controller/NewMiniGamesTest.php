<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Enum\MiniGame;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Tests\SchemaResetter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Blind test et défi Bop It joués de bout en bout par HTTP : écran de la télé, téléphone de l'arbitre et des joueurs. */
class NewMiniGamesTest extends WebTestCase
{
    private const AJAX = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    private const DIR = __DIR__.'/../../public/blind_test';
    private const WORDS = ['Girafe', 'Tournesol', 'Kangourou', 'Bibliotheque', 'Volcan', 'Hirondelle', 'Marmelade', 'Pyramide', 'Escargot', 'Tambourin', 'Crocodile', 'Lampadaire'];

    /** @var list<string> */
    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    /** @return array{0: KernelBrowser, 1: Game, 2: EntityManagerInterface, 3: string} le navigateur est à la fois l'écran et « Zed », l'arbitre */
    private function startedGame(MiniGame $type): array
    {
        foreach (self::WORDS as $word) {
            $path = self::DIR.'/zz-ctrl Groupe '.strrev($word).' - '.$word.'.mp3';
            if (!is_file($path)) {
                file_put_contents($path, 'x');
                $this->created[] = $path;
            }
        }
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        SchemaResetter::reset($em);

        $crawler = $client->request('GET', '/partie/nouvelle');
        $client->submit($crawler->filter('form')->first()->form(['name' => 'Soirée test']));
        $code = basename(\dirname((string) parse_url((string) $client->getResponse()->headers->get('Location'), \PHP_URL_PATH)));
        $crawler = $client->request('GET', '/partie/'.$code.'/ecran');
        $csrf = (string) $crawler->filter('[data-host-csrf-value]')->attr('data-host-csrf-value');

        $crawler = $client->request('GET', '/rejoindre/'.$code);
        $client->submit($crawler->filter('form')->first()->form(['name' => 'Zed']));
        $em->clear();
        $game = $em->getRepository(Game::class)->findOneBy(['code' => $code]);
        $manager = static::getContainer()->get(GameManager::class);
        foreach (['A1', 'A2', 'B1'] as $name) {
            $manager->join($game, $name);
        }
        $manager->startTeamBuilding($game);
        $manager->toggleReferee($game->getPlayers()->findFirst(static fn (int $k, $p) => 'Zed' === $p->getName()));
        $game->setProgram([]);
        $manager->addToProgram($game, $type);
        $manager->startGame($game);
        $manager->finishNaming($game);
        $rounds = static::getContainer()->get(RoundManager::class);
        $rounds->start($rounds->prepare($game, $type->defaultPerTeam(), 10));

        return [$client, $game, $em, $csrf];
    }

    private function referee(KernelBrowser $client, Game $game, string $action, array $data): array
    {
        $client->request('POST', '/j/'.$game->getCode().'/arbitre/'.$action, $data, [], self::AJAX);

        return json_decode((string) $client->getResponse()->getContent(), true);
    }

    public function testBlindTestFromListeningToReveal(): void
    {
        [$client, $game, , $csrf] = $this->startedGame(MiniGame::BlindTest);
        $code = $game->getCode();

        self::assertTrue($this->referee($client, $game, 'blindtest', ['op' => 'lancer'])['ok']);

        $client->request('GET', '/partie/'.$code.'/ecran/panneau');
        self::assertSelectorTextContains('.blind-stage h1', 'Extrait 1');
        $sources = json_decode((string) $client->getCrawler()->filter('[data-blindtest-sources-value]')->attr('data-blindtest-sources-value'), true);
        self::assertCount(10, $sources);
        self::assertStringStartsWith('/blind_test/', $sources[0]);
        $client->request('GET', '/j/'.$code.'/panneau');
        self::assertSelectorTextContains('.blind-count', 'Extrait 1');

        // L'écran enchaîne tout seul : il signale la fin de l'extrait 0.
        $client->request('POST', '/partie/'.$code.'/admin/blindtest/suivant', ['from' => 0], [], ['HTTP_X_CSRF_TOKEN' => $csrf]);
        self::assertResponseIsSuccessful();
        $client->request('GET', '/partie/'.$code.'/ecran/panneau');
        self::assertSelectorTextContains('.blind-stage h1', 'Extrait 2');

        self::assertTrue($this->referee($client, $game, 'blindtest', ['op' => 'stop'])['ok']);
        $client->request('GET', '/j/'.$code.'/panneau');
        self::assertSelectorExists('textarea.blind-form__text');

        $client->request('POST', '/j/'.$code.'/blindtest/liste', ['answers' => "Girafe\nVolcan"], [], self::AJAX);
        self::assertResponseIsSuccessful();
        $client->request('GET', '/j/'.$code.'/panneau');
        self::assertSelectorTextContains('.blind-form__status', '2 musiques');
        self::assertSelectorTextContains('.blind-ref .blind-count', '1 / ');

        self::assertTrue($this->referee($client, $game, 'blindtest', ['op' => 'reveler'])['ok']);
        $client->request('GET', '/partie/'.$code.'/ecran/panneau');
        self::assertSelectorExists('.blind-card__title');
        $crawler = $client->request('GET', '/j/'.$code.'/panneau');
        self::assertSelectorTextContains('.blind-ref', 'Musique 1 / 10');

        // L'arbitre corrige case par case : titre, puis chaque artiste.
        self::assertSelectorExists('.blind-part[data-referee-part-param="t"]');
        self::assertSelectorExists('.blind-part[data-referee-part-param="a0"]');
        $missed = $crawler->filter('.blind-part.is-no');
        $toggle = $missed->first();
        self::assertTrue($this->referee($client, $game, 'blindtest', [
            'op' => 'marquer',
            'team' => $toggle->attr('data-referee-team-param'),
            'track' => $toggle->attr('data-referee-track-param'),
            'part' => $toggle->attr('data-referee-part-param'),
            'found' => '1',
        ])['ok']);
        $crawler = $client->request('GET', '/j/'.$code.'/panneau');
        self::assertCount($missed->count() - 1, $crawler->filter('.blind-part.is-no'));
        self::assertSelectorTextContains('.blind-ref', 'corrigé');

        // Les points d'épreuve ne se donnent pas à la main.
        self::assertFalse($this->referee($client, $game, 'ajuster', ['team' => $game->getTeams()->first()->getId(), 'delta' => 1])['ok']);
    }

    public function testBlindListIsRefusedOutsideTheRecallAndWithoutTheAjaxHeader(): void
    {
        [$client, $game] = $this->startedGame(MiniGame::BlindTest);
        $this->referee($client, $game, 'blindtest', ['op' => 'lancer']);

        $client->request('POST', '/j/'.$game->getCode().'/blindtest/liste', ['answers' => 'x']);
        self::assertResponseStatusCodeSame(400);
        $client->request('POST', '/j/'.$game->getCode().'/blindtest/liste', ['answers' => 'x'], [], self::AJAX);
        self::assertResponseStatusCodeSame(422);
    }

    public function testBopItTurnFromTheRefereePhone(): void
    {
        [$client, $game] = $this->startedGame(MiniGame::BopIt);
        $code = $game->getCode();

        $client->request('GET', '/j/'.$code.'/panneau');
        self::assertSelectorTextContains('.bop-ref', 'Tirer le défi');

        self::assertTrue($this->referee($client, $game, 'bopit', ['op' => 'defi'])['ok']);
        $client->request('GET', '/partie/'.$code.'/ecran/panneau');
        self::assertSelectorExists('.bop-wheel.is-landed');

        self::assertTrue($this->referee($client, $game, 'bopit', ['op' => 'score', 'score' => 7])['ok']);
        $client->request('GET', '/partie/'.$code.'/ecran/panneau');
        self::assertSelectorTextContains('.bop-record', 'Record');
        self::assertFalse($this->referee($client, $game, 'bopit', ['op' => 'score', 'score' => 7])['ok'], 'Il faut tirer le défi du joueur suivant.');
    }
}
