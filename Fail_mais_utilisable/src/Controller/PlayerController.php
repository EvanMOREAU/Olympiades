<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\Player;
use App\Repository\GameRepository;
use App\Service\GameException;
use App\Service\GameManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Côté téléphone : rejoindre une partie et suivre son équipe. */
final class PlayerController extends AbstractController
{
    private const CODE_REQUIREMENT = '[A-Za-z0-9]{4,8}';

    public function __construct(
        private readonly GameManager $manager,
        private readonly GameRepository $games,
    ) {
    }

    #[Route('/creer', name: 'game_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $game = $this->manager->createGame($request->request->getString('name'));

            return $this->redirectToRoute('game_admin', ['code' => $game->getCode(), 'key' => $game->getAdminKey()]);
        }

        return $this->render('game/new.html.twig');
    }

    #[Route('/rejoindre', name: 'game_join', methods: ['GET', 'POST'])]
    public function join(Request $request): Response
    {
        $isPost = $request->isMethod('POST');
        $bag = $isPost ? $request->request : $request->query;
        $code = strtoupper(trim($bag->getString('code')));
        $game = '' !== $code ? $this->games->findOneByCode($code) : null;

        // Joueur déjà inscrit depuis ce téléphone : on le ramène directement à sa partie
        if ($game && $this->currentPlayer($request, $game)) {
            return $this->redirectToRoute('game_player', ['code' => $game->getCode()]);
        }

        if ($isPost) {
            if (!$game) {
                $this->addFlash('error', 'Code inconnu. Vérifie les 5 caractères affichés sur la télé.');
            } else {
                try {
                    $player = $this->manager->addPlayer($game, $request->request->getString('name'));
                    $this->rememberPlayer($request, $player);

                    return $this->redirectToRoute('game_player', ['code' => $game->getCode()]);
                } catch (GameException $e) {
                    $this->addFlash('error', $e->getMessage());
                }
            }
        }

        return $this->render('game/join.html.twig', [
            'code' => $code,
            'name' => $isPost ? $request->request->getString('name') : '',
        ]);
    }

    #[Route('/partie/{code}/joueur', name: 'game_player', requirements: ['code' => self::CODE_REQUIREMENT])]
    public function player(Request $request, string $code): Response
    {
        $game = $this->games->findOneByCode($code) ?? throw $this->createNotFoundException();
        $player = $this->currentPlayer($request, $game);
        if (!$player) {
            return $this->redirectToRoute('game_join', ['code' => $game->getCode()]);
        }

        return $this->render('game/player.html.twig', ['game' => $game, 'player' => $player]);
    }

    /** Fragment HTML rafraîchi en boucle par le téléphone. 410 = joueur retiré de la partie. */
    #[Route('/partie/{code}/joueur/panneau', name: 'game_player_panel', requirements: ['code' => self::CODE_REQUIREMENT])]
    public function panel(Request $request, string $code): Response
    {
        $game = $this->games->findOneByCode($code) ?? throw $this->createNotFoundException();
        $player = $this->currentPlayer($request, $game);
        if (!$player) {
            return new Response('', Response::HTTP_GONE);
        }

        $response = $this->render('game/_player_panel.html.twig', ['game' => $game, 'player' => $player]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function rememberPlayer(Request $request, Player $player): void
    {
        $session = $request->getSession();
        $tokens = $session->get('players', []);
        $tokens[$player->getGame()->getCode()] = $player->getToken();
        $session->set('players', $tokens);
    }

    private function currentPlayer(Request $request, Game $game): ?Player
    {
        $token = $request->getSession()->get('players', [])[$game->getCode()] ?? null;

        return \is_string($token) ? $game->findPlayerByToken($token) : null;
    }
}
