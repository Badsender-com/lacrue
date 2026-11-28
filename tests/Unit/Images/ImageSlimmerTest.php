<?php

declare(strict_types=1);

use App\Domain\Images\ImageCopyFailed;
use App\Domain\Images\ImageInspector;
use App\Domain\Images\ImageSlimmer;
use App\Domain\Images\ImageType;
use App\Domain\Images\MetadataStripper;
use App\Domain\Images\SlimImage;

require_once __DIR__.'/fixtures.php';

function slim(string $bytes, ?bool $gd = null, int $maxOriginalBytes = 300 * 1024): SlimImage
{
    return (new ImageSlimmer(new MetadataStripper, $gd, maxOriginalBytes: $maxOriginalBytes))->slim($bytes, (new ImageInspector)->inspect($bytes));
}

/** Couleur [r, g, b] d'un pixel d'un JPEG produit (GD). */
function pixel(string $jpeg, int $x, int $y): array
{
    $image = imagecreatefromstring($jpeg);
    $rgb = imagecolorat($image, $x, $y);

    return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
}

describe('sans l’extension GD', function (): void {
    it('garde un petit JPEG tel quel, métadonnées retirées', function (): void {
        $result = slim(imageFixture('petite-exif.jpg'), gd: false);

        expect($result->type)->toBe(ImageType::Jpeg)->and([$result->width, $result->height])->toBe([400, 225])
            ->and($result->bytes)->not->toContain('Exif')->not->toContain('CameraMaker')->not->toContain('commentaire secret');
    });

    it('garde un petit PNG sans ses textes', function (): void {
        $result = slim(imageFixture('transparent-texte.png'), gd: false);

        expect($result->type)->toBe(ImageType::Png)->and($result->bytes)->not->toContain('Auteur secret');
    });

    it('ne garde pas une image trop lourde : pas de copie, donc pas d’image', function (): void {
        expect(fn () => slim(imageFixture('photo-exif-gps.jpg'), gd: false, maxOriginalBytes: 10 * 1024))
            ->toThrow(ImageCopyFailed::class, 'trop lourde');
    });

    it('ne garde ni un GIF animé, ni un WebP, ni un GIF', function (string $file): void {
        expect(fn () => slim(imageFixture($file), gd: false))->toThrow(ImageCopyFailed::class, 'GD');
    })->with(['anime.gif', 'fixe.gif', 'image.webp']);

    it('dit qu’il travaille sans GD', function (): void {
        expect((new ImageSlimmer(gd: false))->usesGd())->toBeFalse();
    });
});

describe('avec l’extension GD', function (): void {
    it('réduit une grande photo à 1040 px et la réencode en JPEG, sans EXIF ni position GPS', function (): void {
        $original = imageFixture('photo-exif-gps.jpg');
        $result = slim($original);

        expect($result->type)->toBe(ImageType::Jpeg)->and([$result->width, $result->height])->toBe([1040, 585])
            ->and($result->bytes)->not->toContain('Exif')->not->toContain('CameraMaker')->not->toContain('SecretSoftware')->not->toContain('commentaire secret')
            ->and((new ImageInspector)->inspect($result->bytes)->width)->toBe(1040);
    });

    it('n’agrandit pas une petite image et retire quand même ses métadonnées', function (): void {
        $result = slim(imageFixture('petite-exif.jpg'));

        expect([$result->width, $result->height])->toBe([400, 225])->and($result->bytes)->not->toContain('Exif');
    });

    it('ne garde que la première image d’un GIF animé, en JPEG', function (): void {
        $result = slim(imageFixture('anime.gif'));
        [$r, $g, $b] = pixel($result->bytes, 100, 50);

        expect($result->type)->toBe(ImageType::Jpeg)->and([$result->width, $result->height])->toBe([200, 100])
            ->and(ImageInspector::gifFrames($result->bytes))->toBe(0)
            ->and($r)->toBeGreaterThan(200)->and($g)->toBeLessThan(60)->and($b)->toBeLessThan(60); // rouge : la première image
    });

    it('pose une image transparente sur le fond de la lettre', function (): void {
        $result = slim(imageFixture('transparent-texte.png'));
        [$r, $g, $b] = pixel($result->bytes, 2, 2);

        expect($result->type)->toBe(ImageType::Jpeg)->and($result->bytes)->not->toContain('Auteur secret')
            ->and(abs($r - 0xFF))->toBeLessThan(8)->and(abs($g - 0xFF))->toBeLessThan(8)->and(abs($b - 0xFF))->toBeLessThan(8);
    });

    it('réencode un WebP en JPEG, lisible par toutes les messageries', function (): void {
        $result = slim(imageFixture('image.webp'));

        expect($result->type)->toBe(ImageType::Jpeg)->and([$result->width, $result->height])->toBe([800, 450]);
    });

    it('remet droite une photo d’après son orientation EXIF', function (): void {
        $result = slim(jpegWithOrientation(6)); // 1600 × 900 tournée d'un quart de tour

        expect([$result->width, $result->height])->toBe([900, 1600])->and($result->bytes)->not->toContain('Exif');
    });

    it('produit une copie légère : moins de 150 Ko pour une photo de 1600 px', function (): void {
        expect(strlen(slim(imageFixture('photo-exif-gps.jpg'))->bytes))->toBeLessThan(150 * 1024);
    });
})->skip(fn () => ! extension_loaded('gd'), 'Extension GD absente : chemin de réencodage non testé ici.');
