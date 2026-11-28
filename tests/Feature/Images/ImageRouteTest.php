<?php

declare(strict_types=1);

use App\Domain\Images\ImageUrls;
use App\Models\ImageCopy;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../../Unit/Images/fixtures.php';

uses(RefreshDatabase::class);

function storedCopy(string $source = 'https://basta.example/img/greve.jpg', string $fixture = 'petite-exif.jpg', string $mime = 'image/jpeg'): ImageCopy
{
    $bytes = imageFixture($fixture);

    return ImageCopy::create([
        'hash' => ImageUrls::hash($source), 'source_url' => $source, 'mime_type' => $mime,
        'width' => 400, 'height' => 225, 'size' => strlen($bytes), 'content' => base64_encode($bytes), 'last_used_at' => now(),
    ]);
}

it('sert les octets de la copie avec le bon type et des en-têtes stricts, sans cookie', function (): void {
    $copy = storedCopy();

    $response = $this->get("/i/{$copy->hash}.jpg");

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Length', (string) strlen(imageFixture('petite-exif.jpg')))
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($response->getContent())->toBe(imageFixture('petite-exif.jpg'))
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=31536000')->toContain('immutable')->toContain('public')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('Set-Cookie'))->toBeFalse();
});

it('sert un PNG gardé sans GD avec son propre type', function (): void {
    $copy = storedCopy('https://basta.example/logo.png', 'transparent-texte.png', 'image/png');

    $this->get("/i/{$copy->hash}.png")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get("/i/{$copy->hash}.jpg")->assertNotFound();
});

it('ne note rien de la visite : la copie n’est pas modifiée', function (): void {
    $copy = storedCopy();
    $before = $copy->fresh()->getAttributes();

    $this->get("/i/{$copy->hash}.jpg")->assertOk();

    expect($copy->fresh()->getAttributes())->toBe($before);
});

it('répond 404 pour une empreinte inconnue, mal formée ou une tentative de traversée', function (string $path): void {
    storedCopy();

    $this->get($path)->assertNotFound();
})->with([
    'inconnue' => ['/i/'.str_repeat('a', 64).'.jpg'],
    'trop courte' => ['/i/'.str_repeat('a', 10).'.jpg'],
    'majuscules' => ['/i/'.str_repeat('A', 64).'.jpg'],
    'extension SVG' => ['/i/'.str_repeat('a', 64).'.svg'],
    'sans extension' => ['/i/'.str_repeat('a', 64)],
    'traversée' => ['/i/..%2F..%2F.env.jpg'],
    'traversée encodée deux fois' => ['/i/%252e%252e%252fstorage.jpg'],
    'chemin' => ['/i/../../.env'],
]);

it('répond 404 pour un essai en échec, sans contenu', function (): void {
    ImageCopy::create(['hash' => ImageUrls::hash('https://x.example/a.jpg'), 'source_url' => 'https://x.example/a.jpg', 'attempts' => 1, 'failure' => 'Réponse HTTP 404.']);

    $this->get('/i/'.ImageUrls::hash('https://x.example/a.jpg').'.jpg')->assertNotFound();
});
