<?php

declare(strict_types=1);

use App\Domain\Images\ImageLibrary;
use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageUrls;
use App\Models\ImageCopy;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function copyUsed(string $source, ?string $lastUsed, bool $copied = true, ImagePurpose $purpose = ImagePurpose::Article): ImageCopy
{
    return ImageCopy::create([
        'hash' => ImageUrls::hash($source, $purpose), 'source_url' => $source,
        'mime_type' => $copied ? 'image/jpeg' : null, 'content' => $copied ? base64_encode('octets') : null,
        'failure' => $copied ? null : 'Réponse HTTP 404.', 'attempts' => 1,
        'last_used_at' => $lastUsed === null ? null : now()->modify($lastUsed),
    ]);
}

it('efface les copies inutilisées depuis la durée de conservation, et les échecs aussi anciens', function (): void {
    copyUsed('https://a.example/recente.jpg', '-10 days');
    copyUsed('https://a.example/vieille.jpg', '-91 days');
    copyUsed('https://a.example/echec.jpg', '-100 days', copied: false);

    $this->artisan('lacrue:purge-images')->expectsOutputToContain('2 copies d’images effacées')->assertSuccessful();

    expect(ImageCopy::pluck('source_url')->all())->toBe(['https://a.example/recente.jpg']);
});

it('suit la durée de conservation de la configuration', function (): void {
    config(['lacrue.images.retention_days' => 30]);
    copyUsed('https://a.example/40-jours.jpg', '-40 days');

    $this->artisan('lacrue:purge-images')->assertSuccessful();

    expect(ImageCopy::count())->toBe(0);
});

it('garde le logo d’un média tant qu’il est affiché sur sa fiche', function (): void {
    Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example', 'logo_url' => 'https://basta.example/logo.png']);
    copyUsed('https://basta.example/logo.png', '-400 days', purpose: ImagePurpose::Logo);
    copyUsed('https://basta.example/ancien-logo.png', '-400 days', purpose: ImagePurpose::Logo);

    $this->artisan('lacrue:purge-images')->assertSuccessful();

    expect(ImageCopy::pluck('source_url')->all())->toBe(['https://basta.example/logo.png']);
});

it('garde une image tant qu’une édition récente l’utilise', function (): void {
    copyUsed('https://a.example/lead.jpg', '-89 days');
    $this->travel(2)->days();

    (new ImageLibrary('https://lacrue.media'))->emailUrl('https://a.example/lead.jpg'); // composée aujourd'hui
    $this->artisan('lacrue:purge-images')->assertSuccessful();

    expect(ImageCopy::count())->toBe(1);
});
