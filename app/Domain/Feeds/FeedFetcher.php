<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Network\BlockedUrl;
use App\Domain\Network\OutboundUrlGuard;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Télécharge un flux : requête conditionnelle (ETag, Last-Modified), user-agent avec contact,
 * délai maximum, redirections suivies une à une à travers le garde-fou réseau. Ne lit pas le contenu : c'est le rôle de FeedParser.
 */
final class FeedFetcher
{
    private const ACCEPT = 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9, */*;q=0.8';

    public function __construct(
        private readonly Http $http,
        private readonly string $userAgent,
        private readonly int $timeout = 20,
        private readonly int $connectTimeout = 10,
        private readonly int $maxRedirects = 5,
        private readonly int $maxBytes = 10 * 1024 * 1024,
        private readonly ?OutboundUrlGuard $guard = null,
    ) {}

    /** @param  ?int  $maxBytes  taille maximale accordée à ce flux (ADR 034) ; null : la limite commune */
    public function fetch(string $url, ?string $etag = null, ?string $lastModified = null, ?int $maxBytes = null): FetchResult
    {
        $headers = ['Accept' => self::ACCEPT];
        if ($etag !== null && $etag !== '') {
            $headers['If-None-Match'] = $etag;
        }
        if ($lastModified !== null && $lastModified !== '') {
            $headers['If-Modified-Since'] = $lastModified;
        }

        $started = hrtime(true);
        $guard = $this->guard ?? app(OutboundUrlGuard::class);

        // Redirections suivies à la main : chaque étape passe le garde-fou, et la connexion se fait
        // à l'adresse IP vérifiée (pas de nouvelle résolution DNS entre la vérification et l'appel).
        $movedTo = null;
        for ($hop = 0; ; $hop++) {
            try {
                $checked = $guard->check($url);
            } catch (BlockedUrl $e) {
                return $this->error(null, $started, 'Adresse refusée : '.$e->getMessage());
            }

            $connectedTo = null;
            $tooBig = false;
            $max = $maxBytes ?? $this->maxBytes;
            try {
                $response = $this->http
                    ->withUserAgent($this->userAgent)
                    // Compression acceptée (bande passante), mais décompressée par nous, avec un plafond.
                    ->withHeaders($headers + ['Accept-Encoding' => 'gzip, deflate'])
                    ->timeout($this->timeout)
                    ->connectTimeout($this->connectTimeout)
                    ->withOptions([
                        'allow_redirects' => false,
                        'decode_content' => false,
                        // Transfert coupé dès que le plafond est dépassé (annoncé ou reçu) : un flux
                        // sans fin ne remplit pas la mémoire avant la vérification de taille.
                        'progress' => function (int $total, int $received) use ($max, &$tooBig): bool {
                            return $tooBig = $total > $max || $received > $max;
                        },
                        // http et https seulement (option de Guzzle, qui la passe à cURL ; il refuse
                        // qu'on la donne directement en option cURL).
                        'protocols' => ['http', 'https'],
                        'curl' => [CURLOPT_RESOLVE => [$checked->curlResolve()]],
                        // Dernier filet : l'adresse réellement jointe doit être publique.
                        'on_stats' => function (TransferStats $stats) use (&$connectedTo): void {
                            $ip = $stats->getHandlerStat('primary_ip');
                            $connectedTo = is_string($ip) && $ip !== '' ? $ip : null;
                        },
                    ])
                    ->get($url);
            } catch (ConnectionException $e) {
                if ($tooBig) {
                    return $this->error(null, $started, 'Flux trop volumineux (plus de '.$max.' octets)');
                }

                return $this->error(null, $started, 'Connexion impossible : '.$e->getMessage());
            } catch (Throwable $e) {
                if ($tooBig) {
                    return $this->error(null, $started, 'Flux trop volumineux (plus de '.$max.' octets)');
                }

                return $this->error(null, $started, 'Requête impossible : '.$e->getMessage());
            }

            if ($connectedTo !== null && ! OutboundUrlGuard::isPublic($connectedTo)) {
                return $this->error(null, $started, 'Adresse refusée : la connexion a abouti sur un réseau privé ou réservé.');
            }

            $location = $response->header('Location');
            if (! $response->redirect() || $location === '') {
                return $this->toResult($response, $started, $max, $movedTo);
            }
            if ($hop >= $this->maxRedirects) {
                return $this->error($response->status(), $started, 'Trop de redirections');
            }
            $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
            // Déménagement déclaré (StreetPress) : seulement si toutes les étapes sont permanentes.
            $movedTo = in_array($response->status(), [301, 308], true) && ($hop === 0 || $movedTo !== null) ? $url : null;
        }
    }

    private function toResult(Response $response, int $started, int $maxBytes, ?string $movedTo = null): FetchResult
    {
        $status = $response->status();

        if ($status === 304) {
            return new FetchResult(FetchStatus::NotModified, 304, $this->elapsed($started),
                etag: $this->header($response, 'ETag'), lastModified: $this->header($response, 'Last-Modified'));
        }

        if (! $response->successful()) {
            return $this->error($status, $started, "Réponse HTTP {$status}", self::retryAfter($response->header('Retry-After'), CarbonImmutable::now()->getTimestamp()));
        }

        $announced = $response->header('Content-Length');
        if ($announced !== '' && ctype_digit($announced) && (int) $announced > $maxBytes) {
            return $this->error($status, $started, 'Flux trop volumineux ('.$announced.' octets annoncés)');
        }
        $body = $response->body();
        if (strlen($body) > $maxBytes) {
            return $this->error($status, $started, 'Flux trop volumineux ('.strlen($body).' octets)');
        }
        $body = self::decode($body, strtolower(trim($response->header('Content-Encoding'))), $maxBytes);
        if ($body === null) {
            return $this->error($status, $started, 'Flux trop volumineux une fois décompressé, ou compression illisible');
        }

        return new FetchResult(
            FetchStatus::Ok,
            $status,
            $this->elapsed($started),
            body: $body,
            contentType: $this->header($response, 'Content-Type'),
            etag: $this->header($response, 'ETag'),
            lastModified: $this->header($response, 'Last-Modified'),
            movedTo: $movedTo,
        );
    }

    /**
     * Décompresse le corps (gzip, deflate) sans dépasser le plafond : une petite archive qui se
     * déplierait en plusieurs Go (« bombe de décompression ») est refusée, pas chargée en mémoire.
     * Null : trop gros une fois décompressé, compression inconnue ou corps illisible.
     */
    public static function decode(string $body, string $encoding, int $maxBytes): ?string
    {
        if ($encoding === '' || $encoding === 'identity') {
            return $body;
        }
        if (! in_array($encoding, ['gzip', 'x-gzip', 'deflate'], true)) {
            return null;
        }

        try {
            // zlib_decode lit gzip et zlib ; certains serveurs envoient du deflate brut.
            $decoded = @zlib_decode($body, $maxBytes + 1);
            if ($decoded === false && $encoding === 'deflate') {
                $decoded = @gzinflate($body, $maxBytes + 1);
            }
        } catch (Throwable) {
            return null;
        }

        return is_string($decoded) && strlen($decoded) <= $maxBytes ? $decoded : null;
    }

    private function error(?int $status, int $started, string $message, ?int $retryAfter = null): FetchResult
    {
        return new FetchResult(FetchStatus::Error, $status, $this->elapsed($started), error: $message, retryAfterSeconds: $retryAfter);
    }

    /**
     * En-tête Retry-After : un nombre de secondes ou une date HTTP. Null s'il manque, est illisible ou déjà passé ;
     * plafonné à 7 jours (la collecte applique ensuite son propre plafond).
     */
    public static function retryAfter(string $header, int $now): ?int
    {
        $header = trim($header);
        if ($header === '') {
            return null;
        }
        if (ctype_digit($header)) {
            $seconds = strlen($header) > 7 ? PHP_INT_MAX : (int) $header;
        } else {
            $date = DateTimeImmutable::createFromFormat('D, d M Y H:i:s \\G\\M\\T', $header, new DateTimeZone('UTC'));
            if ($date === false) {
                return null;
            }
            $seconds = $date->getTimestamp() - $now;
        }

        return $seconds > 0 ? min($seconds, 7 * 86400) : null;
    }

    private function header(Response $response, string $name): ?string
    {
        $value = $response->header($name);

        return $value === '' ? null : $value;
    }

    private function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
