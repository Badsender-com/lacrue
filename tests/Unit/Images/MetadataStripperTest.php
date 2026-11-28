<?php

declare(strict_types=1);

use App\Domain\Images\ImageCopyFailed;
use App\Domain\Images\ImageInspector;
use App\Domain\Images\ImageType;
use App\Domain\Images\MetadataStripper;

require_once __DIR__.'/fixtures.php';

it('retire d’un JPEG l’EXIF (appareil, position GPS) et les commentaires, sans abîmer l’image', function (): void {
    $original = imageFixture('photo-exif-gps.jpg');
    $clean = (new MetadataStripper)->strip($original, ImageType::Jpeg);

    expect($original)->toContain('Exif')->toContain('CameraMaker')->toContain('commentaire secret')
        ->and($clean)->not->toContain('Exif')->not->toContain('CameraMaker')->not->toContain('SecretSoftware')->not->toContain('commentaire secret')
        ->and(strlen($clean))->toBeLessThan(strlen($original));
    $info = (new ImageInspector)->inspect($clean);
    expect($info->type)->toBe(ImageType::Jpeg)->and([$info->width, $info->height])->toBe([1600, 900])
        // Les données de l'image (après le début du balayage) sont recopiées à l'octet près.
        ->and(substr($clean, (int) strpos($clean, "\xFF\xDA")))->toBe(substr($original, (int) strpos($original, "\xFF\xDA")));
});

it('retire les textes d’un PNG et garde ses blocs d’image', function (): void {
    $original = imageFixture('transparent-texte.png');
    $clean = (new MetadataStripper)->strip($original, ImageType::Png);

    expect($original)->toContain('Auteur secret')
        ->and($clean)->not->toContain('Auteur secret')->not->toContain('tEXt')
        ->toContain('IHDR')->toContain('IDAT')->toEndWith("IEND\xAE\x42\x60\x82")
        ->and((new ImageInspector)->inspect($clean)->width)->toBe(300);
});

it('ne garde pas sans réencodage un WebP ou un GIF', function (ImageType $type, string $file): void {
    expect(fn () => (new MetadataStripper)->strip(imageFixture($file), $type))->toThrow(ImageCopyFailed::class, 'GD');
})->with([
    'WebP' => [ImageType::Webp, 'image.webp'],
    'GIF' => [ImageType::Gif, 'fixe.gif'],
]);

it('refuse un fichier tronqué plutôt que d’en recopier la moitié', function (): void {
    $jpeg = imageFixture('photo-exif-gps.jpg');
    $png = imageFixture('transparent-texte.png');

    expect(fn () => (new MetadataStripper)->strip(substr($jpeg, 0, 300), ImageType::Jpeg))->toThrow(ImageCopyFailed::class, 'JPEG mal formé')
        ->and(fn () => (new MetadataStripper)->strip(substr($png, 0, 60), ImageType::Png))->toThrow(ImageCopyFailed::class, 'PNG mal formé')
        ->and(fn () => (new MetadataStripper)->strip("\xFF\xD8\xFF\xE1\xFF\xFF", ImageType::Jpeg))->toThrow(ImageCopyFailed::class);
});

it('lit l’orientation EXIF d’un JPEG, 1 par défaut', function (): void {
    expect(MetadataStripper::jpegOrientation(jpegWithOrientation(6)))->toBe(6)
        ->and(MetadataStripper::jpegOrientation(jpegWithOrientation(3)))->toBe(3)
        ->and(MetadataStripper::jpegOrientation(jpegWithOrientation(42)))->toBe(1)
        ->and(MetadataStripper::jpegOrientation(imageFixture('photo-exif-gps.jpg')))->toBe(1)
        ->and(MetadataStripper::jpegOrientation('pas un jpeg'))->toBe(1);
});
