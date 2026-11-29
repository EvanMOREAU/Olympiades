<?php

namespace App\Controller;

use App\Entity\Game;
use App\Repository\GameRepository;
use App\Service\GameException;
use App\Service\GameManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Écran de jeu (celui branché sur la télé) + actions de l'administrateur.
 * L'accès est protégé par la clé secrète présente dans l'URL.
 */
#[Route('/partie/{code}/admin/{key}', requirements: ['code' => '[A-Za-z0-9]{4,8}', 'key' => '[a-f0-9]{32}'])]
final class AdminController extends AbstractController
{
    public function __construct(
        private readonly GameManager $manager,
        private readonly GameRepository $games,
        #[Autowire(env: 'PUBLIC_URL')]
        private readonly string $publicUrl,
    ) {
    }

    #[Route('', name: 'game_admin', methods: ['GET'])]
    public function show(Request $request, string $code, string $key): Response
    {
        $game = $this->load($code, $key);
        $base = rtrim('' !== trim($this->publicUrl) ? $this->publicUrl : $request->getSchemeAndHttpHost(), '/');

        return $this->render('game/admin.html.twig', $this->viewData($game) + [
            'joinUrl' => preg_replace('#^https?://#', '', $base).'/rejoindre',
        ]);
    }

    /** Fragment HTML rafraîchi en boucle par l'écran de jeu. */
    #[Route('/panneau', name: 'game_admin_panel', methods: ['GET'])]
    public function panel(string $code, string $key): Response
    {
        $response = $this->render('game/_admin_panel.html.twig', $this->viewData($this->load($code, $key)));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/equipes', name: 'game_admin_teams', methods: ['POST'])]
    public function formTeams(string $code, string $key): Response
    {
        return $this->act($code, $key, fn (Game $game) => $this->manager->formTeams($game));
    }

    #[Route('/deplacer', name: 'game_admin_move', methods: ['POST'])]
    public function move(Request $request, string $code, string $key): Response
    {
        return $this->act($code, $key, fn (Game $game) => $this->manager->movePlayer(
            $game,
            $request->request->getInt('player'),
            $request->request->getInt('team'),
        ));
    }

    #[Route('/exclure/{id}', name: 'game_admin_kick', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function kick(string $code, string $key, int $id): Response
    {
        return $this->act($code, $key, fn (Game $game) => $this->manager->removePlayer($game, $id));
    }

    #[Route('/lancer', name: 'game_admin_start', methods: ['POST'])]
    public function start(string $code, string $key): Response
    {
        return $this->act($code, $key, fn (Game $game) => $this->manager->start($game));
    }

    private function act(string $code, string $key, callable $action): Response
    {
        $game = $this->load($code, $key);
        try {
            $action($game);
        } catch (GameException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('game_admin', ['code' => $game->getCode(), 'key' => $game->getAdminKey()]);
    }

    private function load(string $code, string $key): Game
    {
        $game = $this->games->findOneByCode($code);
        if (!$game || !hash_equals($game->getAdminKey(), $key)) {
            throw $this->createNotFoundException();
        }

        return $game;
    }

    /** @return array<string, mixed> */
    private function viewData(Game $game): array
    {
        return [
            'game' => $game,
            'teamSize' => GameManager::TEAM_SIZE,
            'maxPlayers' => GameManager::MAX_PLAYERS,
        ];
    }
}
