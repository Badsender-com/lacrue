<?php

declare(strict_types=1);

namespace App\Domain\Images;

use App\Domain\Network\BlockedUrl;
use App\Domain\Network\OutboundUrlGuard;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Télécharge une image d'un média, par le serveur de l'instance, jamais à l'ouverture de la lettre.
 *
 * Mêmes protections que la lecture des flux (FeedFetcher) : chaque adresse, redirections comprises,
 * passe le garde-fou réseau (http ou https, ports 80 et 443, pas d'IP interne) et la connexion est
 * épinglée sur l'IP vérifiée ; l'IP réellement jointe est contrôlée à la fin. En plus : délai court,
 * pas de décompression (Accept-Encoding: identity), taille plafonnée à l'annonce (Content-Length),
 * pendant le transfert (coupé dès le plafond dépassé) et à l'arrivée.
 */
final class ImageDownloader
{
    private const ACCEPT = 'image/jpeg, image/png, image/webp, image/gif;q=0.8, image/x-icon;q=0.5';

    public function __construct(
        private readonly Http $http,
        private readonly OutboundUrlGuard $guard,
        private readonly string $userAgent,
        private readonly int $timeout = 10,
        private readonly int $connectTimeout = 5,
        private readonly int $maxRedirects = 3,
        private readonly int $maxBytes = 5 * 1024 * 1024,
    ) {}

    /** @throws ImageCopyFailed */
    public function download(string $url): string
    {
        for ($hop = 0; ; $hop++) {
            try {
                $checked = $this->guard->check($url);
            } catch (BlockedUrl $e) {
                throw new ImageCopyFailed('Adresse refusée : '.$e->getMessage());
            }

            $connectedTo = null;
            $tooBig = false;
            $max = $this->maxBytes;
            try {
                $response = $this->http
                    ->withUserAgent($this->userAgent)
                    ->withHeaders(['Accept' => self::ACCEPT, 'Accept-Encoding' => 'identity'])
                    ->timeout($this->timeout)
                    ->connectTimeout($this->connectTimeout)
                    ->withOptions([
                        'allow_redirects' => false,
                        'decode_content' => false,
                        'protocols' => ['http', 'https'],
                        'curl' => [CURLOPT_RESOLVE => [$checked->curlResolve()]],
                        // Transfert coupé dès que le plafond est dépassé (annoncé ou reçu).
                        'progress' => function (int $total, int $received) use ($max, &$tooBig): bool {
                            return $tooBig = $total > $max || $received > $max;
                        },
                        'on_stats' => function (TransferStats $stats) use (&$connectedTo): void {
                            $ip = $stats->getHandlerStat('primary_ip');
                            $connectedTo = is_string($ip) && $ip !== '' ? $ip : null;
                        },
                    ])
                    ->get($url);
            } catch (Throwable $e) {
                if ($tooBig) {
                    throw new ImageCopyFailed($this->tooBigMessage());
                }
                throw new ImageCopyFailed(
                    $e instanceof ConnectionException ? 'Serveur injoignable ou trop lent.' : 'Requête impossible.',
                    hostUnreachable: $e instanceof ConnectionException,
                );
            }

            if ($connectedTo !== null && ! OutboundUrlGuard::isPublic($connectedTo)) {
                throw new ImageCopyFailed('Adresse refusée : la connexion a abouti sur un réseau privé ou réservé.');
            }

            $location = $response->header('Location');
            if ($response->redirect() && $location !== '') {
                if ($hop >= $this->maxRedirects) {
                    throw new ImageCopyFailed('Trop de redirections.');
                }
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                continue;
            }

            if (! $response->successful()) {
                throw new ImageCopyFailed('Réponse HTTP '.$response->status().'.');
            }
            $announced = $response->header('Content-Length');
            if (($announced !== '' && ctype_digit($announced) && (int) $announced > $this->maxBytes) || $tooBig) {
                throw new ImageCopyFailed($this->tooBigMessage());
            }
            $body = $response->body();
            if (strlen($body) > $this->maxBytes) {
                throw new ImageCopyFailed($this->tooBigMessage());
            }

            return $body;
        }
    }

    private function tooBigMessage(): string
    {
        return $this->maxBytes >= 1024 * 1024
            ? sprintf('Fichier trop volumineux (plus de %d Mo).', intdiv($this->maxBytes, 1024 * 1024))
            : sprintf('Fichier trop volumineux (plus de %d Ko).', max(1, intdiv($this->maxBytes, 1024)));
    }
}
