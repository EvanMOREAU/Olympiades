<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Round;
use App\Entity\RoundParticipant;
use App\Repository\GameRepository;
use App\Service\GameException;
use App\Entity\Team;
use App\Service\BlindTestManager;
use App\Service\BopItManager;
use App\Service\DubbingManager;
use App\Service\GameManager;
use App\Service\RoundManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Côté téléphone : rejoindre une partie avec un code et suivre son équipe. */
class PlayerController extends AbstractController
{
    public function __construct(
        private readonly GameRepository $games,
        private readonly GameManager $manager,
        private readonly RoundManager $rounds,
        private readonly DubbingManager $dubbing,
        private readonly BlindTestManager $blindTest,
        private readonly BopItManager $bopIt,
    ) {
    }

    #[Route('/rejoindre/{code}', name: 'player_join', methods: ['GET', 'POST'], defaults: ['code' => null])]
    public function join(Request $request, ?string $code = null): Response
    {
        if ($request->isMethod('GET')) {
            $this->manager->purgeAbandoned();
        }
        $session = $request->getSession();
        $error = null;
        $name = trim((string) $request->request->get('name', ''));

        if ($request->isMethod('POST')) {
            $code = (string) $request->request->get('code', $code);
        } elseif (null === $code && \is_string($request->query->get('code'))) {
            $code = $request->query->get('code');
        }
        $code = null !== $code ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '') : null;

        // Déjà inscrit depuis ce téléphone ? On le renvoie directement sur son écran.
        if ($code && $this->currentPlayer($request, $this->games->findOneByCode($code))) {
            return $this->redirectToRoute('player_screen', ['code' => $code]);
        }

        if ($request->isMethod('POST')) {
            $game = $code ? $this->games->findOneByCode($code) : null;
            if (!$this->isCsrfTokenValid('player_join', (string) $request->request->get('_token'))) {
                $error = 'Formulaire expiré, réessaie.';
            } elseif (null === $game) {
                $error = 'Aucune partie ne correspond à ce code.';
            } else {
                try {
                    $player = $this->manager->join($game, $name);
                    $session->set(self::sessionKey($game), $player->getToken());

                    return $this->redirectToRoute('player_screen', ['code' => $game->getCode()], 303);
                } catch (GameException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return $this->render('player/join.html.twig', [
            'code' => $code,
            'name' => $name,
            'error' => $error,
            'openGames' => array_map(
                fn (Game $g) => ['game' => $g, 'mine' => null !== $this->currentPlayer($request, $g)],
                $this->games->findJoinable(),
            ),
        ], new Response(status: $error ? 422 : 200));
    }

    #[Route('/j/{code}', name: 'player_screen', methods: ['GET'])]
    public function screen(string $code, Request $request): Response
    {
        [$game, $player] = $this->context($code, $request);
        if (null === $player) {
            return $this->redirectToRoute('player_join', ['code' => $game->getCode()]);
        }

        return $this->render('player/screen.html.twig', ['game' => $game, 'player' => $player]);
    }

    #[Route('/j/{code}/panneau', name: 'player_panel', methods: ['GET'])]
    public function panel(string $code, Request $request): Response
    {
        if (null === $this->games->findOneByCode($code)) {
            return new Response('', Response::HTTP_GONE);
        }
        [$game, $player] = $this->context($code, $request);
        if (null === $player) {
            // Joueur exclu (ou session perdue) : le panneau se recharge et renvoie vers l'inscription.
            return new Response('', Response::HTTP_GONE);
        }

        $known = $request->query->get('v');
        if (null !== $known && (int) $known === $game->getVersion()) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }
        $response = $this->render('player/_panel.html.twig', ['game' => $game, 'player' => $player]);
        $response->headers->set('X-Game-Version', (string) $game->getVersion());

        return $response;
    }

    #[Route('/j/{code}/vote', name: 'player_vote', methods: ['POST'])]
    public function vote(string $code, Request $request): JsonResponse
    {
        // L'en-tête personnalisé ne peut pas être envoyé par un formulaire d'un autre site (protection CSRF).
        if ('XMLHttpRequest' !== $request->headers->get('X-Requested-With')) {
            return new JsonResponse(['ok' => false, 'error' => 'Requête invalide.'], 400);
        }
        [, $player] = $this->context($code, $request);
        if (null === $player) {
            return new JsonResponse(['ok' => false, 'error' => 'Tu ne fais pas partie de cette partie.'], 403);
        }

        try {
            $this->manager->toggleVote($player, (int) $request->request->get('name', -1));
        } catch (GameException $e) {
            return new JsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return new JsonResponse(['ok' => true]);
    }

    /**
     * Commandes depuis un téléphone pendant les épreuves.
     * - Arbitres (un ou deux) : lancer, chrono, terminer… ; points, rires, cartes et changements de joueur
     *   uniquement pour l'équipe qu'ils surveillent.
     * - Joueur en piste : peut tirer sa propre carte (mot interdit, vendeur…).
     */
    #[Route('/j/{code}/arbitre/{action}', name: 'player_referee', methods: ['POST'], requirements: ['action' => 'rire|deux|rien|ajuster|terminer|preparer|demarrer|annuler|cloturer|soiree|remplacer|retirer|carte|acteur|chrono|video|projection|blindtest|bopit'])]
    public function referee(string $code, string $action, Request $request): JsonResponse
    {
        if ('XMLHttpRequest' !== $request->headers->get('X-Requested-With')) {
            return new JsonResponse(['ok' => false, 'error' => 'Requête invalide.'], 400);
        }
        [$game, $player] = $this->context($code, $request);
        if (null === $player) {
            return new JsonResponse(['ok' => false, 'error' => 'Tu ne fais pas partie de cette partie.'], 403);
        }
        $round = $game->getCurrentRound();
        $denied = static fn (string $why = 'Tu n\'es pas arbitre de cette équipe.') => new JsonResponse(['ok' => false, 'error' => $why], 403);
        $teamById = static fn (int $id): ?Team => $game->getTeams()->findFirst(static fn (int $k, Team $t) => $t->getId() === $id);

        try {
            // Tirer sa propre carte : le joueur « en piste » peut le faire sans être arbitre.
            if ('carte' === $action && !$player->isReferee()) {
                $team = $player->getTeam();
                $round ?? throw new GameException('Aucune épreuve en cours.');
                if (null === $team || 'team' !== $round->getType()->cardMode() || 'actor' !== $round->getType()->cardAudience()
                    || $round->getActor($team)?->getPlayer() !== $player) {
                    return $denied('Ce n\'est pas ton tour.');
                }
                $this->rounds->drawCard($round, $team);

                return new JsonResponse(['ok' => true]);
            }
            if (!$player->isReferee()) {
                return $denied('Tu n\'es pas arbitre de cette soirée.');
            }

            // Actions sans épreuve en cours : préparer la suivante, clore la soirée.
            if ('preparer' === $action) {
                $type = $game->getNextMiniGame();
                $this->rounds->prepare(
                    $game,
                    (int) $request->request->get('per_team', $type?->defaultPerTeam() ?? 1),
                    (int) $request->request->get('points', $type?->defaultPoints() ?? 10),
                );

                return new JsonResponse(['ok' => true]);
            }
            if ('soiree' === $action) {
                $this->manager->finishGame($game);

                return new JsonResponse(['ok' => true]);
            }
            $round ?? throw new GameException('Aucune épreuve en cours.');

            // Actions qui visent une équipe : réservées à l'arbitre qui la surveille.
            $team = null;
            if (\in_array($action, ['rire', 'ajuster', 'acteur'], true) || ('carte' === $action && 'team' === $round->getType()->cardMode())) {
                $team = $teamById((int) $request->request->get('team')) ?? throw new GameException('Équipe inconnue.');
            }
            if ('blindtest' === $action && 'marquer' === $request->request->get('op')) {
                $team = $teamById((int) $request->request->get('team')) ?? throw new GameException('Équipe inconnue.');
            }
            if ('bopit' === $action && 'score' === $request->request->get('op')) {
                $team = $this->bopIt->current($round)?->getTeam() ?? throw new GameException('Aucun joueur en lice.');
            }
            if (\in_array($action, ['remplacer', 'retirer'], true)) {
                $participant = $round->getParticipants()->findFirst(static fn (int $k, RoundParticipant $p) => $p->getId() === (int) $request->request->get('participant'));
                $team = $participant?->getTeam() ?? throw new GameException('Joueur inconnu.');
            }
            $selfActor = 'carte' === $action && null !== $team && $team === $player->getTeam()
                && 'team' === $round->getType()->cardMode() && 'actor' === $round->getType()->cardAudience()
                && $round->getActor($team)?->getPlayer() === $player;
            if (null !== $team && !$selfActor && !$game->canJudge($player, $team)) {
                return $denied();
            }

            match ($action) {
                'rire' => $this->rounds->laughed($round, $team),
                'rien' => $this->rounds->nobodyLaughed($round),
                'deux' => $this->rounds->bothLaughed($round),
                'ajuster' => $this->rounds->adjust($round, $team, (int) $request->request->get('delta')),
                'terminer' => $this->rounds->finish($round),
                'demarrer' => $this->rounds->start($round),
                'annuler' => $this->rounds->cancel($round),
                'cloturer' => $this->rounds->close($round),
                'carte' => $this->rounds->drawCard($round, $team),
                'acteur' => $this->rounds->nextActor($round, $team),
                'video' => $this->rounds->video($round, '1' === $request->request->get('stop')),
                'projection' => $this->dubbing->show($round, (string) $request->request->get('op')),
                'blindtest' => $this->blindTestAction($round, (string) $request->request->get('op'), $team, $request),
                'bopit' => match ((string) $request->request->get('op')) {
                    'defi' => $this->bopIt->draw($round),
                    'score' => $this->bopIt->score($round, (int) $request->request->get('score', -1)),
                    'passer' => $this->bopIt->skip($round),
                    default => throw new GameException('Action inconnue.'),
                },
                'chrono' => $this->rounds->timer($round, '1' === $request->request->get('stop')),
                'remplacer' => $this->rounds->substitute(
                    $round,
                    (int) $request->request->get('participant'),
                    '' !== (string) $request->request->get('player') ? (int) $request->request->get('player') : null,
                ),
                'retirer' => $this->rounds->withdraw($round, (int) $request->request->get('participant')),
            };
        } catch (GameException $e) {
            return new JsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return new JsonResponse(['ok' => true]);
    }
    /**
     * Doublage express : le joueur en lice reçoit sa scène et envoie l'enregistrement fait avec le micro de son téléphone.
     * Il ne peut agir que pour lui-même. Réponse de « scene » : {ok, video: {id, label, src}}.
     */
    #[Route('/j/{code}/doublage/{op}', name: 'player_dubbing', methods: ['POST'], requirements: ['op' => 'scene|enregistrer'])]
    public function dubbing(string $code, string $op, Request $request): JsonResponse
    {
        if ('XMLHttpRequest' !== $request->headers->get('X-Requested-With')) {
            return new JsonResponse(['ok' => false, 'error' => 'Requête invalide.'], 400);
        }
        [$game, $player] = $this->context($code, $request);
        if (null === $player) {
            return new JsonResponse(['ok' => false, 'error' => 'Tu ne fais pas partie de cette partie.'], 403);
        }

        try {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            if ('scene' === $op) {
                // « keep » : garder la scène déjà attribuée ; sinon on en tire une autre au hasard.
                $video = '1' === $request->request->get('keep')
                    ? $this->dubbing->ensureVideo($round, $player)
                    : $this->dubbing->assignVideo($round, $player, null);

                return new JsonResponse(['ok' => true, 'video' => $video]);
            }

            $file = $request->files->get('audio');
            if (!$file instanceof UploadedFile) {
                throw new GameException('Aucun enregistrement reçu (fichier trop lourd ?).');
            }
            $this->dubbing->store($round, $player, $file);
        } catch (GameException $e) {
            return new JsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return new JsonResponse(['ok' => true]);
    }

    /** Blind test, côté joueur : envoyer sa liste de musiques reconnues (pendant la restitution). */
    #[Route('/j/{code}/blindtest/liste', name: 'player_blind_answers', methods: ['POST'])]
    public function blindAnswers(string $code, Request $request): JsonResponse
    {
        if ('XMLHttpRequest' !== $request->headers->get('X-Requested-With')) {
            return new JsonResponse(['ok' => false, 'error' => 'Requête invalide.'], 400);
        }
        [$game, $player] = $this->context($code, $request);
        if (null === $player) {
            return new JsonResponse(['ok' => false, 'error' => 'Tu ne fais pas partie de cette partie.'], 403);
        }
        try {
            $round = $game->getCurrentRound() ?? throw new GameException('Aucune épreuve en cours.');
            $this->blindTest->submitAnswers($round, $player, (string) $request->request->get('answers', ''));
        } catch (GameException $e) {
            return new JsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return new JsonResponse(['ok' => true]);
    }

    /** Commandes de l'arbitre pour le blind test. */
    private function blindTestAction(Round $round, string $op, ?Team $team, Request $request): void
    {
        match ($op) {
            'manches' => $this->blindTest->setMax($round, (int) $request->request->get('value')),
            'lancer' => $this->blindTest->startManche($round),
            'passer' => $this->blindTest->listenNext($round),
            'stop' => $this->blindTest->stopListening($round),
            'reveler' => $this->blindTest->startReveal($round),
            'suivante' => $this->blindTest->revealNext($round),
            'marquer' => $this->blindTest->mark($round, $team ?? throw new GameException('Équipe inconnue.'), (int) $request->request->get('track'), (string) $request->request->get('part', 't'), '1' === $request->request->get('found')),
            default => throw new GameException('Action inconnue.'),
        };
    }

    /** @return array{0: Game, 1: ?Player} */
    private function context(string $code, Request $request): array
    {
        $game = $this->games->findOneByCode($code) ?? throw $this->createNotFoundException('Partie introuvable.');

        return [$game, $this->currentPlayer($request, $game)];
    }

    private function currentPlayer(Request $request, ?Game $game): ?Player
    {
        if (null === $game) {
            return null;
        }
        $token = $request->getSession()->get(self::sessionKey($game));

        return \is_string($token) ? $game->findPlayerByToken($token) : null;
    }

    private static function sessionKey(Game $game): string
    {
        return 'player_'.$game->getCode();
    }
}
