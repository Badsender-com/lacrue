<?php

declare(strict_types=1);

use App\Domain\Images\ImageCopyFailed;
use App\Domain\Images\ImageDownloader;
use App\Domain\Network\HostResolver;
use App\Domain\Network\OutboundUrlGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\FakeHostResolver;

require_once __DIR__.'/../../Unit/Images/fixtures.php';

const IMG_URL = 'https://basta.example/img/greve.jpg';

function downloader(int $maxBytes = 5 * 1024 * 1024): ImageDownloader
{
    return new ImageDownloader(app(Factory::class), app(OutboundUrlGuard::class), 'LaCrue/test (+https://lacrue.media; contact@lacrue.media)', maxBytes: $maxBytes);
}

it('télécharge une image avec le user-agent du projet, sans décompression', function (): void {
    Http::fake([IMG_URL => Http::response(imageFixture('petite-exif.jpg'), 200, ['Content-Type' => 'image/jpeg'])]);

    expect(downloader()->download(IMG_URL))->toBe(imageFixture('petite-exif.jpg'));
    Http::assertSent(fn (Request $r): bool => str_starts_with($r->header('User-Agent')[0], 'LaCrue/')
        && $r->header('Accept-Encoding') === ['identity']
        && str_contains($r->header('Accept')[0], 'image/jpeg'));
});

it('refuse une image sur le réseau interne, sans faire la requête', function (string $url, array $map): void {
    app()->instance(HostResolver::class, new FakeHostResolver($map));
    Http::fake(['*' => Http::response('secret', 200)]);

    expect(fn () => app(ImageDownloader::class)->download($url))->toThrow(ImageCopyFailed::class, 'Adresse refusée');
    Http::assertNothingSent();
})->with([
    'nom qui mène au réseau privé' => ['https://interne.example/logo.png', ['interne.example' => ['10.0.0.8']]],
    'boucle locale' => ['http://127.0.0.1/image.jpg', []],
    'métadonnées du cloud' => ['http://169.254.169.254/latest/meta-data/', []],
    'localhost' => ['http://localhost/image.jpg', []],
    'IPv6 locale' => ['http://[::1]/image.jpg', []],
    'autre protocole' => ['file:///etc/passwd', []],
    'autre port' => ['https://basta.example:8443/image.jpg', []],
]);

it('refuse une redirection vers une adresse interne, sans la suivre', function (): void {
    app()->instance(HostResolver::class, new FakeHostResolver(['interne.example' => ['192.168.1.10']]));
    Http::fake([
        IMG_URL => Http::response('', 302, ['Location' => 'http://interne.example/admin.png']),
        'http://interne.example/*' => Http::response(imageFixture('petite-exif.jpg'), 200),
    ]);

    expect(fn () => app(ImageDownloader::class)->download(IMG_URL))->toThrow(ImageCopyFailed::class, 'Adresse refusée');
    Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'interne.example'));
});

it('suit une redirection vers une adresse publique, chaque saut vérifié', function (): void {
    Http::fake([
        IMG_URL => Http::response('', 301, ['Location' => '/cdn/greve.jpg']),
        'https://basta.example/cdn/greve.jpg' => Http::response(imageFixture('petite-exif.jpg'), 200),
    ]);

    expect(app(ImageDownloader::class)->download(IMG_URL))->toBe(imageFixture('petite-exif.jpg'));
});

it('s’arrête après trop de redirections', function (): void {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://basta.example/boucle'])]);

    expect(fn () => app(ImageDownloader::class)->download(IMG_URL))->toThrow(ImageCopyFailed::class, 'Trop de redirections');
});

it('refuse un fichier trop gros, annoncé ou reçu', function (): void {
    Http::fake([
        IMG_URL => Http::response(str_repeat('a', 2048), 200),
        'https://basta.example/annonce.jpg' => Http::response('petit', 200, ['Content-Length' => (string) (6 * 1024 * 1024)]),
    ]);

    expect(fn () => downloader(maxBytes: 1024)->download(IMG_URL))->toThrow(ImageCopyFailed::class, 'trop volumineux')
        ->and(fn () => downloader()->download('https://basta.example/annonce.jpg'))->toThrow(ImageCopyFailed::class, 'trop volumineux');
});

it('signale une réponse en échec', function (int $status): void {
    Http::fake([IMG_URL => Http::response('Non', $status)]);

    expect(fn () => app(ImageDownloader::class)->download(IMG_URL))->toThrow(ImageCopyFailed::class, "Réponse HTTP {$status}");
})->with([403, 404, 500]);

it('signale un serveur injoignable, pour laisser ses autres images à la passe suivante', function (): void {
    Http::fake([IMG_URL => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);

    try {
        app(ImageDownloader::class)->download(IMG_URL);
        $this->fail('Une erreur était attendue.');
    } catch (ImageCopyFailed $e) {
        expect($e->hostUnreachable)->toBeTrue()->and($e->getMessage())->toContain('injoignable');
    }
});

it('lit avec le vrai client cURL, sans réseau : les options de sécurité sont acceptées', function (): void {
    // IP publique de documentation, port fermé : une erreur de connexion, jamais un refus des options.
    app()->instance(HostResolver::class, new FakeHostResolver(['injoignable.example' => ['192.0.2.1']]));
    $downloader = new ImageDownloader(new Factory, app(OutboundUrlGuard::class), 'LaCrue/test', timeout: 1, connectTimeout: 1);

    try {
        $downloader->download('https://injoignable.example/image.jpg');
        $this->fail('Une erreur était attendue.');
    } catch (ImageCopyFailed $e) {
        // Une option refusée par Guzzle donnerait « Requête impossible » : ici, c'est bien la connexion qui échoue.
        expect($e->hostUnreachable)->toBeTrue()->and($e->getMessage())->toContain('injoignable');
    }
})->skip(fn () => ! function_exists('curl_init'), 'cURL absent');
