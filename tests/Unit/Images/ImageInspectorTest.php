<?php

declare(strict_types=1);

use App\Domain\Images\ImageCopyFailed;
use App\Domain\Images\ImageInspector;
use App\Domain\Images\ImageType;

require_once __DIR__.'/fixtures.php';

it('reconnaît les formats acceptés et leurs dimensions', function (string $file, ImageType $type, int $width, int $height): void {
    $info = (new ImageInspector)->inspect(imageFixture($file));

    expect($info->type)->toBe($type)->and($info->width)->toBe($width)->and($info->height)->toBe($height);
})->with([
    'JPEG' => ['photo-exif-gps.jpg', ImageType::Jpeg, 1600, 900],
    'PNG' => ['transparent-texte.png', ImageType::Png, 300, 200],
    'WebP' => ['image.webp', ImageType::Webp, 800, 450],
    'GIF' => ['fixe.gif', ImageType::Gif, 120, 60],
]);

it('repère un GIF animé, et un GIF fixe', function (): void {
    expect((new ImageInspector)->inspect(imageFixture('anime.gif'))->animated)->toBeTrue()
        ->and((new ImageInspector)->inspect(imageFixture('fixe.gif'))->animated)->toBeFalse()
        ->and(ImageInspector::gifFrames(imageFixture('anime.gif')))->toBe(3)
        ->and(ImageInspector::gifFrames(imageFixture('fixe.gif')))->toBe(1);
});

it('compte sans planter les images d’un GIF tronqué ou vide', function (): void {
    $gif = imageFixture('anime.gif');

    expect(ImageInspector::gifFrames(substr($gif, 0, 60)))->toBeLessThanOrEqual(1)
        ->and(ImageInspector::gifFrames('GIF89a'))->toBe(0)
        ->and(ImageInspector::gifFrames(''))->toBe(0);
});

it('refuse un SVG, même annoncé comme image', function (string $svg): void {
    expect(fn () => (new ImageInspector)->inspect($svg))->toThrow(ImageCopyFailed::class, 'SVG');
})->with([
    'SVG simple' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'avec déclaration XML' => ['<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>'],
    'avec BOM et espaces' => ["\xEF\xBB\xBF  \n<svg/>"],
    'page HTML' => ['<!doctype html><html><body>Erreur 404</body></html>'],
]);

it('refuse un faux JPEG : du texte derrière un en-tête d’image', function (): void {
    $fake = "\xFF\xD8\xFF\xE0".str_repeat('<?php echo "pas une image"; ?>', 20);

    expect(fn () => (new ImageInspector)->inspect($fake))->toThrow(ImageCopyFailed::class, 'pas une image lisible');
});

it('refuse un fichier vide ou d’un autre format (BMP)', function (): void {
    $bmp = 'BM'.pack('V', 58).pack('v', 0).pack('v', 0).pack('V', 54).pack('V', 40).pack('V', 1).pack('V', 1).pack('v', 1).pack('v', 24).str_repeat("\0", 28);

    expect(fn () => (new ImageInspector)->inspect(''))->toThrow(ImageCopyFailed::class, 'vide')
        ->and(fn () => (new ImageInspector)->inspect($bmp))->toThrow(ImageCopyFailed::class);
});

it('refuse une image dont le début ne correspond pas au format lu', function (): void {
    // Un PNG précédé d'octets parasites : getimagesize peut le lire, la signature ne correspond plus.
    $png = imageFixture('transparent-texte.png');

    expect(fn () => (new ImageInspector)->inspect("\0".$png))->toThrow(ImageCopyFailed::class);
});

it('refuse une image aux dimensions démesurées avant tout décodage', function (int $width, int $height): void {
    expect(fn () => (new ImageInspector(maxPixels: 25_000_000))->inspect(jpegClaiming($width, $height)))
        ->toThrow(ImageCopyFailed::class, 'démesurée');
})->with([
    'côté trop long' => [20000, 100],
    'trop de pixels' => [6000, 6000],
]);

it('accepte une grande photo raisonnable', function (): void {
    expect((new ImageInspector(maxPixels: 25_000_000))->inspect(jpegClaiming(6000, 4000))->width)->toBe(6000);
});
