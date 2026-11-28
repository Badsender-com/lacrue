<?php

declare(strict_types=1);

use App\Domain\Images\ImageDimensions;
use App\Domain\Images\ImageType;
use App\Domain\Images\ImageUrls;

describe('dimensions de la copie', function (): void {
    it('réduit une grande image à 1040 px de large en gardant les proportions', function (): void {
        expect(ImageDimensions::fit(1600, 900))->toBe([1040, 585])
            ->and(ImageDimensions::fit(4000, 3000))->toBe([1040, 780])
            ->and(ImageDimensions::fit(3000, 6000))->toBe([1040, 2080]);
    });

    it('n’agrandit jamais une petite image', function (): void {
        expect(ImageDimensions::fit(400, 225))->toBe([400, 225])
            ->and(ImageDimensions::fit(1040, 10))->toBe([1040, 10]);
    });

    it('garde au moins un pixel de haut pour une bande très étroite', function (): void {
        expect(ImageDimensions::fit(20000, 3))->toBe([1040, 1]);
    });

    it('suit la largeur affichée dans la lettre, le double pour les écrans denses', function (): void {
        expect(ImageDimensions::DISPLAY_WIDTH)->toBe(520)->and(ImageDimensions::MAX_WIDTH)->toBe(1040)
            ->and(ImageDimensions::fit(1600, 800, 520))->toBe([520, 260]);
    });

    it('refuse des dimensions nulles', function (): void {
        expect(fn () => ImageDimensions::fit(0, 10))->toThrow(InvalidArgumentException::class);
    });
});

describe('adresses des copies', function (): void {
    it('nomme une copie par l’empreinte SHA-256 de l’adresse d’origine', function (): void {
        $hash = ImageUrls::hash('https://basta.example/img/greve.jpg');

        expect($hash)->toBe(hash('sha256', 'https://basta.example/img/greve.jpg'))
            ->and(ImageUrls::hash('  https://basta.example/img/greve.jpg '))->toBe($hash)
            ->and(ImageUrls::isHash($hash))->toBeTrue();
    });

    it('construit une adresse absolue sur le domaine de l’instance, sans rien de l’origine', function (): void {
        $hash = ImageUrls::hash('https://basta.example/img/greve.jpg?utm=x');

        expect(ImageUrls::absolute('https://lacrue.media/', $hash, ImageType::Jpeg))->toBe("https://lacrue.media/i/{$hash}.jpg")
            ->and(ImageUrls::absolute('http://localhost:8080', $hash, ImageType::Png))->toBe("http://localhost:8080/i/{$hash}.png")
            ->and(ImageUrls::path($hash, ImageType::Webp))->toBe("/i/{$hash}.webp")
            ->and(ImageUrls::absolute('https://lacrue.media', $hash, ImageType::Jpeg))->not->toContain('basta');
    });

    it('refuse une empreinte mal formée ou une adresse d’instance douteuse', function (string $hash): void {
        expect(ImageUrls::isHash($hash))->toBeFalse()
            ->and(fn () => ImageUrls::path($hash, ImageType::Jpeg))->toThrow(InvalidArgumentException::class);
    })->with([
        'trop courte' => [str_repeat('a', 63)],
        'majuscules' => [str_repeat('A', 64)],
        'traversée' => ['../../../../etc/passwd'],
        'retour à la ligne' => [str_repeat('a', 64)."\n"],
        'vide' => [''],
    ]);

    it('refuse une adresse d’instance qui n’est pas http(s)', function (string $appUrl): void {
        expect(fn () => ImageUrls::absolute($appUrl, str_repeat('a', 64), ImageType::Jpeg))->toThrow(InvalidArgumentException::class);
    })->with(['javascript:alert(1)', '//lacrue.media', 'https://user@lacrue.media', '']);
});

describe('formats', function (): void {
    it('lit le format sur les premiers octets', function (): void {
        expect(ImageType::Jpeg->matchesSignature("\xFF\xD8\xFF\xE0"))->toBeTrue()
            ->and(ImageType::Png->matchesSignature("\x89PNG\r\n\x1A\n...."))->toBeTrue()
            ->and(ImageType::Gif->matchesSignature('GIF89a'))->toBeTrue()
            ->and(ImageType::Webp->matchesSignature('RIFF0000WEBPVP8 '))->toBeTrue()
            ->and(ImageType::Jpeg->matchesSignature('<svg'))->toBeFalse()
            ->and(ImageType::Webp->matchesSignature('RIFF0000WAVE'))->toBeFalse();
    });

    it('associe extensions et types, sans SVG', function (): void {
        expect(ImageType::fromExtension('jpg'))->toBe(ImageType::Jpeg)
            ->and(ImageType::fromExtension('svg'))->toBeNull()
            ->and(ImageType::fromImagetype(IMAGETYPE_BMP))->toBeNull()
            ->and(ImageType::tryFrom('image/svg+xml'))->toBeNull();
    });
});
