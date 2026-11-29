<?php

namespace App\Controller;

use App\Service\GameException;
use App\Service\Updater;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Panel d'administration du site : mise à jour automatique depuis le dépôt GitHub.
 *
 * Protégé par un mot de passe (UPDATE_ADMIN_PASSWORD_HASH, voir `php bin/console app:update:password`) :
 * tant qu'il n'est pas défini, le panel est désactivé. Connexion limitée à 5 essais / 15 min par adresse IP.
 */
#[Route('/admin/mise-a-jour')]
class UpdateController extends AbstractController
{
    private const SESSION_KEY = 'update_admin_at';
    private const SESSION_LIFETIME = 1800;

    public function __construct(
        private readonly Updater $updater,
        private readonly RateLimiterFactoryInterface $updateLoginLimiter,
        #[Autowire('%env(UPDATE_ADMIN_PASSWORD_HASH)%')] private readonly string $passwordHash,
    ) {
    }

    #[Route('', name: 'update_panel', methods: ['GET'])]
    public function panel(Request $request): Response
    {
        if ('' === $this->passwordHash) {
            return $this->render('admin/update_disabled.html.twig', status: Response::HTTP_SERVICE_UNAVAILABLE);
        }
        if (!$this->authenticated($request)) {
            return $this->render('admin/update_login.html.twig', ['error' => null]);
        }

        return $this->render('admin/update.html.twig', [
            'status' => $this->updater->status(),
            'run' => $this->updater->lastRun(),
            'log' => $this->updater->logTail(),
            'active_games' => $this->updater->activeGames(),
        ]);
    }

    #[Route('/connexion', name: 'update_login', methods: ['POST'])]
    public function login(Request $request): Response
    {
        if ('' === $this->passwordHash) {
            return $this->redirectToRoute('update_panel');
        }
        $limit = $this->updateLoginLimiter->create($request->getClientIp() ?? 'inconnu')->consume();
        $error = null;
        if (!$limit->isAccepted()) {
            $error = 'Trop de tentatives. Réessaie dans quelques minutes.';
        } elseif (!$this->isCsrfTokenValid('update_login', (string) $request->request->get('_token'))) {
            $error = 'Formulaire expiré, réessaie.';
        } elseif (!password_verify((string) $request->request->get('password', ''), $this->passwordHash)) {
            $error = 'Mot de passe incorrect.';
            usleep(400_000); // ralentit les essais en rafale
        } else {
            $session = $request->getSession();
            $session->migrate(true); // nouvel identifiant de session après connexion
            $session->set(self::SESSION_KEY, time());

            return $this->redirectToRoute('update_panel', [], 303);
        }

        return $this->render('admin/update_login.html.twig', ['error' => $error], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/deconnexion', name: 'update_logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        if ($this->isCsrfTokenValid('update', (string) $request->request->get('_token'))) {
            $request->getSession()->remove(self::SESSION_KEY);
        }

        return $this->redirectToRoute('update_panel', [], 303);
    }

    /** « Vérifier les mises à jour » : interroge GitHub et renvoie les nouveautés. */
    #[Route('/verifier', name: 'update_check', methods: ['POST'])]
    public function check(Request $request): JsonResponse
    {
        if ($denied = $this->guard($request)) {
            return $denied;
        }

        return new JsonResponse(['ok' => true, 'status' => $this->updater->check(), 'active_games' => $this->updater->activeGames()]);
    }

    /** Avancement de la mise à jour en cours (interrogé par la page toutes les 1,5 s). */
    #[Route('/etat', name: 'update_state', methods: ['GET'])]
    public function state(Request $request): JsonResponse
    {
        if (!$this->authenticated($request)) {
            return new JsonResponse(['ok' => false, 'error' => 'Session expirée, recharge la page.'], 401);
        }

        return new JsonResponse(['ok' => true, 'run' => $this->updater->lastRun(), 'log' => $this->updater->logTail()], headers: ['Cache-Control' => 'no-store']);
    }

    /** « Mettre à jour maintenant ». */
    #[Route('/lancer', name: 'update_launch', methods: ['POST'])]
    public function launch(Request $request): JsonResponse
    {
        if ($denied = $this->guard($request)) {
            return $denied;
        }
        try {
            $active = $this->updater->activeGames();
            if ($active > 0 && '1' !== $request->request->get('confirm')) {
                throw new GameException(\sprintf('%d partie%s en cours : confirme pour les interrompre quelques instants.', $active, $active > 1 ? 's sont' : ' est'));
            }
            $this->updater->launch();
        } catch (GameException $e) {
            return new JsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return new JsonResponse(['ok' => true]);
    }

    private function authenticated(Request $request): bool
    {
        if ('' === $this->passwordHash) {
            return false;
        }
        $session = $request->getSession();
        $at = $session->get(self::SESSION_KEY);
        if (!\is_int($at) || time() - $at > self::SESSION_LIFETIME) {
            $session->remove(self::SESSION_KEY);

            return false;
        }
        $session->set(self::SESSION_KEY, time()); // la session se prolonge tant qu'on l'utilise

        return true;
    }

    /** Contrôle d'accès des actions : connecté, requête AJAX et jeton CSRF. */
    private function guard(Request $request): ?JsonResponse
    {
        if (!$this->authenticated($request)) {
            return new JsonResponse(['ok' => false, 'error' => 'Session expirée, recharge la page.'], 401);
        }
        if ('XMLHttpRequest' !== $request->headers->get('X-Requested-With') || !$this->isCsrfTokenValid('update', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['ok' => false, 'error' => 'Requête invalide, recharge la page.'], 403);
        }

        return null;
    }
}
