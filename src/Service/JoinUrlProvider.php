<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Construit l'URL que les téléphones doivent ouvrir pour rejoindre une partie.
 * Si l'écran TV est ouvert via « localhost », l'URL est réécrite avec l'IP du
 * réseau local, sinon les téléphones ne pourraient pas joindre l'ordinateur.
 */
class JoinUrlProvider
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%env(default::APP_PUBLIC_URL)%')]
        private readonly ?string $publicUrl = null,
    ) {
    }

    public function forCode(string $code, Request $request): string
    {
        $path = $this->urls->generate('player_join', ['code' => $code]);

        if (null !== $this->publicUrl && '' !== $this->publicUrl) {
            return rtrim($this->publicUrl, '/').$path;
        }

        $host = $request->getHost();
        if (\in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
            $host = $this->detectLanIp() ?? $host;
        }

        $port = $request->getPort();
        $defaultPort = 'https' === $request->getScheme() ? 443 : 80;

        return $request->getScheme().'://'.$host.($port !== $defaultPort ? ':'.$port : '').$path;
    }

    private function detectLanIp(): ?string
    {
        // Une socket UDP « connectée » n'envoie aucun paquet mais révèle l'interface sortante.
        $socket = @stream_socket_client('udp://192.0.2.1:9', $errno, $errstr, 1);
        if (false === $socket) {
            return null;
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        if (false === $name || !preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $name, $m) || str_starts_with($m[1], '127.')) {
            return null;
        }

        return $m[1];
    }
}
