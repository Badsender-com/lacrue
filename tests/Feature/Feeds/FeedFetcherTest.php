<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedFetcher;
use App\Domain\Feeds\FetchStatus;
use App\Domain\Network\HostResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\FakeHostResolver;

const FEED_URL = 'https://courrier-vallees.example/feed/';

it('télécharge un flux et garde ETag et Last-Modified', function (): void {
    Http::fake([FEED_URL => Http::response(feedFixture('wordpress.xml'), 200, [
        'Content-Type' => 'application/rss+xml; charset=UTF-8',
        'ETag' => '"abc123"',
        'Last-Modified' => 'Sat, 21 Nov 2026 07:57:33 GMT',
    ])]);

    $result = app(FeedFetcher::class)->fetch(FEED_URL);

    expect($result->status)->toBe(FetchStatus::Ok)
        ->and($result->httpStatus)->toBe(200)
        ->and($result->body)->toContain('<rss')
        ->and($result->contentType)->toBe('application/rss+xml; charset=UTF-8')
        ->and($result->etag)->toBe('"abc123"')
        ->and($result->lastModified)->toBe('Sat, 21 Nov 2026 07:57:33 GMT')
        ->and($result->durationMs)->toBeGreaterThanOrEqual(0);
});

it('s’annonce avec un user-agent qui nomme le projet et donne un contact', function (): void {
    Http::fake([FEED_URL => Http::response(feedFixture('wordpress.xml'))]);

    app(FeedFetcher::class)->fetch(FEED_URL);

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->header('User-Agent')[0], 'LaCrue/')
        && str_contains($request->header('User-Agent')[0], 'lacrue.media')
        && str_contains($request->header('User-Agent')[0], '@'));
});

it('fait une requête conditionnelle quand on connaît ETag et Last-Modified', function (): void {
    Http::fake([FEED_URL => Http::response('', 304, ['ETag' => '"abc123"'])]);

    $result = app(FeedFetcher::class)->fetch(FEED_URL, '"abc123"', 'Sat, 21 Nov 2026 07:57:33 GMT');

    expect($result->status)->toBe(FetchStatus::NotModified)
        ->and($result->httpStatus)->toBe(304)
        ->and($result->body)->toBeNull()
        ->and($result->isOk())->toBeFalse();
    Http::assertSent(fn (Request $request): bool => $request->header('If-None-Match') === ['"abc123"']
        && $request->header('If-Modified-Since') === ['Sat, 21 Nov 2026 07:57:33 GMT']);
});

it('ne fait pas de requête conditionnelle sans ETag ni Last-Modified', function (): void {
    Http::fake([FEED_URL => Http::response(feedFixture('wordpress.xml'))]);

    app(FeedFetcher::class)->fetch(FEED_URL);

    Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('If-None-Match') && ! $request->hasHeader('If-Modified-Since'));
});

it('renvoie une erreur propre sur une réponse HTTP en échec', function (int $status): void {
    Http::fake([FEED_URL => Http::response('Not Found', $status)]);

    $result = app(FeedFetcher::class)->fetch(FEED_URL);

    expect($result->status)->toBe(FetchStatus::Error)
        ->and($result->httpStatus)->toBe($status)
        ->and($result->error)->toBe("Réponse HTTP {$status}")
        ->and($result->body)->toBeNull();
})->with([404, 410, 500, 503]);

it('renvoie une erreur propre quand le serveur est injoignable', function (): void {
    Http::fake([FEED_URL => fn () => throw new ConnectionException('cURL error 6: Could not resolve host')]);

    $result = app(FeedFetcher::class)->fetch(FEED_URL);

    expect($result->status)->toBe(FetchStatus::Error)
        ->and($result->httpStatus)->toBeNull()
        ->and($result->error)->toContain('Connexion impossible');
});

it('refuse un corps trop volumineux', function (): void {
    Http::fake([FEED_URL => Http::response(str_repeat('a', 2048))]);
    $fetcher = new FeedFetcher(app(Factory::class), 'LaCrue/test', maxBytes: 1024);

    $result = $fetcher->fetch(FEED_URL);

    expect($result->status)->toBe(FetchStatus::Error)->and($result->error)->toContain('trop volumineux');
});

it('accorde à un flux la taille maximale qu’on lui a donnée', function (): void {
    Http::fake([FEED_URL => Http::response(str_repeat('a', 2048))]);
    $fetcher = new FeedFetcher(app(Factory::class), 'LaCrue/test', maxBytes: 1024);

    expect($fetcher->fetch(FEED_URL, maxBytes: 4096)->status)->toBe(FetchStatus::Ok)
        ->and($fetcher->fetch(FEED_URL, maxBytes: 1000)->error)->toContain('trop volumineux');
});

it('décompresse un flux gzip ou deflate', function (): void {
    $xml = '<rss><channel><title>Ok</title></channel></rss>';
    $fetcher = new FeedFetcher(app(Factory::class), 'LaCrue/test', maxBytes: 1024);

    Http::fake([FEED_URL => Http::response(gzencode($xml), 200, ['Content-Encoding' => 'gzip'])]);
    expect($fetcher->fetch(FEED_URL)->body)->toBe($xml);

    expect(FeedFetcher::decode(gzdeflate($xml), 'deflate', 1024))->toBe($xml)
        ->and(FeedFetcher::decode(gzcompress($xml), 'deflate', 1024))->toBe($xml)
        ->and(FeedFetcher::decode($xml, '', 1024))->toBe($xml);
});

it('refuse une bombe de décompression sans la déplier en mémoire', function (): void {
    // 50 Mo de zéros tiennent en quelques dizaines de Ko une fois compressés.
    $bomb = gzencode(str_repeat("\0", 50 * 1024 * 1024), 9);
    Http::fake([FEED_URL => Http::response($bomb, 200, ['Content-Encoding' => 'gzip'])]);
    $fetcher = new FeedFetcher(app(Factory::class), 'LaCrue/test', maxBytes: 1024 * 1024);

    $result = $fetcher->fetch(FEED_URL);

    expect(strlen($bomb))->toBeLessThan(1024 * 1024)
        ->and($result->status)->toBe(FetchStatus::Error)
        ->and($result->error)->toContain('décompressé');
});

it('refuse une compression inconnue ou un corps compressé illisible', function (): void {
    expect(FeedFetcher::decode('abc', 'br', 1024))->toBeNull()
        ->and(FeedFetcher::decode('pas du gzip', 'gzip', 1024))->toBeNull();
});

it('refuse un flux dont la taille annoncée dépasse le plafond', function (): void {
    Http::fake([FEED_URL => Http::response('<rss/>', 200, ['Content-Length' => '999999999'])]);
    $fetcher = new FeedFetcher(app(Factory::class), 'LaCrue/test', maxBytes: 1024);

    expect($fetcher->fetch(FEED_URL)->error)->toContain('annoncés');
});

it('transmet tel quel le corps d’une page HTML, que FeedParser refusera', function (): void {
    Http::fake([FEED_URL => Http::response(feedFixture('page-html.html'), 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

    $result = app(FeedFetcher::class)->fetch(FEED_URL);

    expect($result->status)->toBe(FetchStatus::Ok)->and($result->contentType)->toStartWith('text/html');
});

it('refuse un flux qui mène au réseau interne, y compris par une redirection', function (): void {
    app()->instance(HostResolver::class, new FakeHostResolver(['interne.example' => ['10.0.0.8']]));
    Http::fake([
        'https://public.example/feed' => Http::response('', 302, ['Location' => 'http://interne.example/admin']),
        'http://interne.example/*' => Http::response('secret', 200),
    ]);

    $direct = app(FeedFetcher::class)->fetch('http://interne.example/feed');
    $redirected = app(FeedFetcher::class)->fetch('https://public.example/feed');

    expect($direct->error)->toContain('Adresse refusée')
        ->and($redirected->error)->toContain('Adresse refusée');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'interne.example'));
});

it('suit une redirection vers une adresse publique', function (): void {
    Http::fake([
        'https://ancien.example/feed' => Http::response('', 301, ['Location' => '/nouveau']),
        'https://ancien.example/nouveau' => Http::response('<rss/>', 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    $result = app(FeedFetcher::class)->fetch('https://ancien.example/feed');
    expect($result->body)->toBe('<rss/>')
        // Redirection permanente : l'adresse à jour est gardée, pour le diagnostic.
        ->and($result->movedTo)->toBe('https://ancien.example/nouveau');
});

it('ne retient pas une redirection temporaire comme un déménagement', function (): void {
    Http::fake([
        'https://ancien.example/feed' => Http::response('', 302, ['Location' => '/nouveau']),
        'https://ancien.example/nouveau' => Http::response('<rss/>', 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    expect(app(FeedFetcher::class)->fetch('https://ancien.example/feed')->movedTo)->toBeNull();
});

it('lit un flux avec le vrai client cURL, sans réseau : l’option refusée se voit à l’appel', function (): void {
    // Requête vers une IP publique de documentation, port fermé : on veut une erreur de connexion,
    // pas un refus de Guzzle sur les options (« is not supported because it conflicts »).
    app()->instance(HostResolver::class, new FakeHostResolver(['injoignable.example' => ['192.0.2.1']]));
    $fetcher = new FeedFetcher(new Factory, 'LaCrue/test', timeout: 1, connectTimeout: 1);

    $error = (string) $fetcher->fetch('https://injoignable.example/feed')->error;

    expect($error)->not->toContain('not supported')->not->toContain('conflicts');
})->skip(fn () => ! function_exists('curl_init'), 'cURL absent');
