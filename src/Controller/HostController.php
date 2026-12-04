<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Team;
use App\Repository\GameRepository;
use App\Service\GameException;
use App\Enum\MiniGame;
use App\Entity\Round;
use App\Service\BlindTestManager;
use App\Service\DubbingManager;
use App\Service\GameManager;
use App\Service\RoundManager;
use App\Service\JoinUrlProvider;
use App\Service\QrCodeGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Création de la partie et écran « maître du jeu » (celui branché sur la télé). */
class HostController extends AbstractController
{
    public function __construct(
        private readonly GameRepository $games,
        private readonly GameManager $manager,
        private readonly RoundManager $rounds,
        private readonly DubbingManager $dubbing,
        private readonly BlindTestManager $blindTest,
    ) {
    }

    #[Route('/partie/nouvelle', name: 'game_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $error = null;
        $name = (string) $request->request->get('name', 'Les Olympiades des 104 ans');

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('game_new', (string) $request->request->get('_token'))) {
                $error = 'Formulaire expiré, réessaie.';
            } else {
                try {
                    $this->manager->purgeAbandoned();
                    $game = $this->manager->create($name, (int) $request->request->get('max_players', Game::DEFAULT_MAX_PLAYERS));
                    $request->getSession()->set(self::sessionKey($game), $game->getAdminToken());

                    return $this->redirectToRoute('game_host', ['code' => $game->getCode()], 303);
                } catch (GameException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return $this->render('game/new.html.twig', ['name' => $name, 'max_players' => (int) $request->request->get('max_players', Game::DEFAULT_MAX_PLAYERS), 'error' => $error], new Response(status: $error ? 422 : 200));
    }

    #[Route('/partie/{code}/ecran', name: 'game_host', methods: ['GET'])]
    public function host(string $code, Request $request, JoinUrlProvider $joinUrl, QrCodeGenerator $qr): Response
    {
        return $this->render('game/host.html.twig', $this->viewData($code, $request, $joinUrl, $qr));
    }

    #[Route('/partie/{code}/ecran/panneau', name: 'game_host_panel', methods: ['GET'])]
    public function panel(string $code, Request $request, JoinUrlProvider $joinUrl, QrCodeGenerator $qr): Response
    {
        // Mise à jour « à la demande » : si la version connue du navigateur est à jour, on ne rend rien (204).
        $game = $this->adminGame($code, $request);
        $this->manager->touch($game);
        $known = $request->query->get('v');
        if (null !== $known && (int) $known === $game->getVersion()) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $response = $this->render('game/_host_panel.html.twig', $this->viewData($code, $request, $joinUrl, $qr));
        $response->headers->set('X-Game-Version', (string) $game->getVersion());

        return $response;
    }

    /** @return array{game: Game, join_url: string, qr_svg: string, admin_csrf: string} */
    private function viewData(string $code, Request $request, JoinUrlProvider $joinUrl, QrCodeGenerator $qr): array
    {
        $game = $this->adminGame($code, $request);
        $this->manager->touch($game);
        $url = $joinUrl->forCode($game->getCode(), $request);

        // Jeton anti-CSRF des actions admin (envoyé en en-tête par le JS), lié à la session de l'admin.
        $session = $request->getSession();
        $csrfKey = 'csrf_'.self::sessionKey($game);
        if (!$session->has($csrfKey)) {
            $session->set($csrfKey, bin2hex(random_bytes(16)));
        }

        return ['game' => $game, 'join_url' => $url, 'qr_svg' => $qr->svg($url), 'admin_csrf' => $session->get($csrfKey)];
    }

    #[Route('/partie/{code}/admin/equipes', name: 'game_build_teams', methods: ['POST'])]
    public function buildTeams(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->startTeamBuilding($g));
    }

    #[Route('/partie/{code}/admin/melanger', name: 'game_shuffle', methods: ['POST'])]
    public function shuffle(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->shuffle($g));
    }

    #[Route('/partie/{code}/admin/rouvrir', name: 'game_reopen', methods: ['POST'])]
    public function reopen(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->reopenLobby($g));
    }

    #[Route('/partie/{code}/admin/lancer', name: 'game_start', methods: ['POST'])]
    public function start(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->startGame($g));
    }

    #[Route('/partie/{code}/admin/noms', name: 'game_finish_naming', methods: ['POST'])]
    public function finishNaming(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->finishNaming($g));
    }

    #[Route('/partie/{code}/admin/epreuve', name: 'round_prepare', methods: ['POST'])]
    public function prepareRound(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($request) {
            $type = $game->getNextMiniGame();
            $this->rounds->prepare(
                $game,
                (int) $request->request->get('per_team', $type?->defaultPerTeam() ?? 1),
                (int) $request->request->get('points', $type?->defaultPoints() ?? 10),
            );
        });
    }

    /** Capacité maximale de la partie (avant le lancement). */
    #[Route('/partie/{code}/admin/capacite', name: 'game_capacity', methods: ['POST'])]
    public function capacity(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->setMaxPlayers($g, (int) $request->request->get('value')));
    }

    /** Réglage du programme (avant le lancement) : ajouter, retirer, déplacer, mode aléatoire / ordonné. */
    #[Route('/partie/{code}/admin/programme/{op}', name: 'game_program', methods: ['POST'], requirements: ['op' => 'ajouter|retirer|monter|descendre|mode'])]
    public function program(string $code, string $op, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($op, $request) {
            $index = (int) $request->request->get('index', -1);
            match ($op) {
                'ajouter' => $this->manager->addToProgram($game, MiniGame::tryFrom((string) $request->request->get('type')) ?? throw new GameException('Épreuve inconnue.')),
                'retirer' => $this->manager->removeFromProgram($game, $index),
                'monter' => $this->manager->moveInProgram($game, $index, -1),
                'descendre' => $this->manager->moveInProgram($game, $index, 1),
                'mode' => $this->manager->setProgramMode($game, (string) $request->request->get('mode')),
            };
        });
    }

    /** Ferme la partie (retour à l'accueil) : tout est supprimé, les téléphones sont renvoyés vers l'inscription. */
    #[Route('/partie/{code}/admin/fermer', name: 'game_close', methods: ['POST'])]
    public function close(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->close($g));
    }

    #[Route('/partie/{code}/admin/soiree/terminer', name: 'game_finish', methods: ['POST'])]
    public function finishGame(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->finishGame($g));
    }

    /** Actions de l'organisateur sur l'épreuve en cours (coup d'envoi, annulation, fin, retour au classement). */
    #[Route('/partie/{code}/admin/epreuve/{action}', name: 'round_action', methods: ['POST'], requirements: ['action' => 'demarrer|annuler|terminer|cloturer'])]
    public function roundAction(string $code, string $action, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($action) {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            match ($action) {
                'demarrer' => $this->rounds->start($round),
                'annuler' => $this->rounds->cancel($round),
                'terminer' => $this->rounds->finish($round),
                'cloturer' => $this->rounds->close($round),
            };
        });
    }

    /** Remplace un joueur de l'épreuve par un coéquipier au choix (ou tiré au sort si aucun n'est précisé). */
    #[Route('/partie/{code}/admin/epreuve/remplacer', name: 'round_substitute', methods: ['POST'])]
    public function substitute(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($request) {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            $player = (string) $request->request->get('player', '');
            $this->rounds->substitute($round, (int) $request->request->get('participant'), '' !== $player ? (int) $player : null);
        });
    }

    /** Retire un joueur de l'épreuve sans le remplacer (son équipe garde au moins un joueur). */
    #[Route('/partie/{code}/admin/epreuve/retirer', name: 'round_withdraw', methods: ['POST'])]
    public function withdraw(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($request) {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            $this->rounds->withdraw($round, (int) $request->request->get('participant'));
        });
    }

    /**
     * Doublage express : choisir la scène d'un joueur (au hasard si aucune n'est précisée), enregistrer ou effacer son doublage.
     * Réponse de « scene » : {ok, video: {id, label, src}}.
     */
    #[Route('/partie/{code}/admin/doublage/{id}/{op}', name: 'dub_action', methods: ['POST'], requirements: ['id' => '\d+', 'op' => 'scene|enregistrer|effacer'])]
    public function dubbingAction(string $code, int $id, string $op, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($id, $op, $request) {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            $player = $this->findPlayer($game, $id);

            return match ($op) {
                'scene' => ['video' => $this->dubbing->assignVideo($round, $player, (string) $request->request->get('video', ''))],
                'enregistrer' => $this->storeDubbing($round, $player, $request),
                'effacer' => $this->dubbing->clear($round, $player),
            };
        });
    }

    /** Projection des doublages : l'écran enchaîne lui-même les passages (« next » avec « from »). */
    #[Route('/partie/{code}/admin/doublage/projection/{op}', name: 'dub_show', methods: ['POST'], requirements: ['op' => 'start|next|prev|replay|stop'])]
    public function dubbingShow(string $code, string $op, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($op, $request) {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            $from = $request->request->has('from') ? (int) $request->request->get('from') : null;

            return $this->dubbing->show($round, $op, $from);
        });
    }

    /** Blind test : l'écran a fini de jouer l'extrait « from » et passe au suivant (ignoré si l'arbitre a déjà avancé). */
    #[Route('/partie/{code}/admin/blindtest/suivant', name: 'blind_next', methods: ['POST'])]
    public function blindNext(string $code, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($request) {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            $this->blindTest->listenNext($round, (int) $request->request->get('from', -1));
        });
    }

    /** Écoute d'un doublage enregistré (réservé à l'organisateur). */
    #[Route('/partie/{code}/ecran/doublage/{id}/audio', name: 'dub_audio', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function dubbingAudio(string $code, int $id, Request $request): Response
    {
        $game = $this->adminGame($code, $request);
        $round = $game->getCurrentRound() ?? throw $this->createNotFoundException();
        $take = $this->dubbing->takeFile($round, $this->findPlayer($game, $id)) ?? throw $this->createNotFoundException();

        return new BinaryFileResponse($take['path'], 200, ['Content-Type' => $take['mime'], 'Cache-Control' => 'no-store']);
    }

    /** @return array<string, mixed> */
    private function storeDubbing(Round $round, Player $player, Request $request): array
    {
        $file = $request->files->get('audio');
        if (!$file instanceof UploadedFile) {
            throw new GameException('Aucun enregistrement reçu (fichier trop lourd ?).');
        }
        $this->dubbing->store($round, $player, $file);

        return [];
    }

    #[Route('/partie/{code}/admin/joueur/{id}/deplacer', name: 'game_move_player', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function movePlayer(string $code, int $id, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($id, $request) {
            $player = $this->findPlayer($game, $id);
            $teamId = $request->request->get('team');
            if ('referee' === $teamId) {
                $this->manager->toggleReferee($player);

                return;
            }
            $team = null;
            if (null !== $teamId && '' !== $teamId && 'none' !== $teamId) {
                $team = $game->getTeams()->findFirst(static fn (int $k, Team $t) => $t->getId() === (int) $teamId)
                    ?? throw new GameException('Équipe inconnue.');
            }
            $this->manager->movePlayer($player, $team);
        });
    }

    #[Route('/partie/{code}/admin/joueur/{id}/exclure', name: 'game_kick_player', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function kickPlayer(string $code, int $id, Request $request): JsonResponse
    {
        return $this->act($request, $code, fn (Game $g) => $this->manager->kick($this->findPlayer($g, $id)));
    }

    #[Route('/partie/{code}/admin/equipe/{id}/renommer', name: 'game_rename_team', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function renameTeam(string $code, int $id, Request $request): JsonResponse
    {
        return $this->act($request, $code, function (Game $game) use ($id, $request) {
            $team = $game->getTeams()->findFirst(static fn (int $k, Team $t) => $t->getId() === $id)
                ?? throw new GameException('Équipe inconnue.');
            $this->manager->renameTeam($team, (string) $request->request->get('name', ''));
        });
    }

    public static function sessionKey(Game $game): string
    {
        return 'admin_'.$game->getCode();
    }

    /** Exécute une action admin : contrôle d'accès + CSRF + traduction des erreurs métier en JSON. */
    private function act(Request $request, string $code, callable $action): JsonResponse
    {
        $game = $this->adminGame($code, $request);
        $expected = (string) $request->getSession()->get('csrf_'.self::sessionKey($game), '');
        if ('' === $expected || !hash_equals($expected, (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['ok' => false, 'error' => 'Session expirée, recharge la page.'], 403);
        }

        try {
            $result = $action($game);
        } catch (GameException $e) {
            return new JsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        // Une action peut renvoyer des données au navigateur (ex. la scène tirée au sort).
        return new JsonResponse(['ok' => true] + (\is_array($result) ? $result : []));
    }

    private function adminGame(string $code, Request $request): Game
    {
        $game = $this->games->findOneByCode($code) ?? throw $this->createNotFoundException('Partie introuvable.');

        // Lien de reprise : /partie/CODE/ecran?cle=… rend la main à l'administrateur.
        $key = $request->query->get('cle');
        if (\is_string($key) && hash_equals($game->getAdminToken(), $key)) {
            $request->getSession()->set(self::sessionKey($game), $key);
        }

        $stored = $request->getSession()->get(self::sessionKey($game));
        if (!\is_string($stored) || !hash_equals($game->getAdminToken(), $stored)) {
            throw $this->createAccessDeniedException('Tu n\'es pas l\'administrateur de cette partie.');
        }

        return $game;
    }

    private function findPlayer(Game $game, int $id): Player
    {
        return $game->getPlayers()->findFirst(static fn (int $k, Player $p) => $p->getId() === $id)
            ?? throw new GameException('Joueur introuvable.');
    }
}
