<?php

namespace App\EventListener;

use App\Service\Updater;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Pendant une mise à jour, les fichiers du site changent : les visiteurs reçoivent « 503 maintenance ».
 * Les écrans de jeu (qui interrogent le serveur en continu) affichent « connexion perdue » puis se rétablissent
 * tout seuls à la fin. Le panel de mise à jour reste accessible pour suivre l'avancement.
 *
 * Juste après une mise à jour, la première requête vide l'OPcache de PHP-FPM (sinon, avec
 * opcache.validate_timestamps=0, l'ancien code des fichiers modifiés resterait en mémoire et ferait planter le site)
 * puis renvoie le visiteur sur la même adresse, servie cette fois avec le nouveau code.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
final class MaintenanceListener
{
    public function __construct(private readonly Updater $updater)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        if (!$this->updater->isMaintenance()) {
            if ($this->updater->consumeOpcacheReset() && \function_exists('opcache_reset') && opcache_reset()) {
                // 307 : même méthode et même corps pour un POST.
                $event->setResponse(new RedirectResponse($event->getRequest()->getRequestUri(), Response::HTTP_TEMPORARY_REDIRECT, ['Cache-Control' => 'no-store']));
            }

            return;
        }
        if (str_starts_with($event->getRequest()->getPathInfo(), '/admin/mise-a-jour')) {
            return;
        }

        $event->setResponse(new Response(
            '<!DOCTYPE html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Mise à jour…</title>'
            .'<body style="font-family:sans-serif;background:#0b1026;color:#fff;display:grid;place-items:center;min-height:100vh;text-align:center">'
            .'<div><h1>🔧 Mise à jour en cours</h1><p>Le site revient dans quelques instants.</p></div>'
            .'<script>setTimeout(() => location.reload(), 5000)</script>',
            Response::HTTP_SERVICE_UNAVAILABLE,
            ['Retry-After' => '30', 'Cache-Control' => 'no-store'],
        ));
    }
}
