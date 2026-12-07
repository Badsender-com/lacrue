<?php

declare(strict_types=1);

use App\Domain\Images\IcoImage;

require_once __DIR__.'/fixtures.php';

it('tire le plus grand PNG d’un ICO', function (): void {
    $small = logoPng(16, 16, 0);
    $large = logoPng(256, 256, 0);
    $bmp = str_repeat("\x28\x00\x00\x00", 20);

    expect(IcoImage::largestPng(icoOf([[16, 16, $small], [32, 32, $bmp], [256, 256, $large]])))->toBe($large)
        ->and(IcoImage::largestPng(icoOf([[256, 256, $large], [16, 16, $small]])))->toBe($large);
});

it('ne tire rien d’un ICO en BMP seul, ni d’autre chose qu’un ICO', function (): void {
    expect(IcoImage::largestPng(icoOf([[32, 32, str_repeat("\x28\x00\x00\x00", 20)]])))->toBeNull()
        ->and(IcoImage::largestPng(logoPng(32, 32, 0)))->toBeNull()
        ->and(IcoImage::largestPng(''))->toBeNull();
});

it('ignore une entrée qui sort du fichier ou un ICO tronqué', function (): void {
    $png = logoPng(32, 32, 0);
    $ico = icoOf([[32, 32, $png]]);

    expect(IcoImage::largestPng(substr($ico, 0, -10)))->toBeNull()
        ->and(IcoImage::largestPng(substr($ico, 0, 12)))->toBeNull()
        // Position qui pointe dans l'en-tête.
        ->and(IcoImage::largestPng(substr_replace($ico, pack('V', 0), 6 + 12, 4)))->toBeNull()
        // Annonce 1000 images.
        ->and(IcoImage::largestPng(substr_replace($ico, pack('v', 1000), 4, 2)))->toBeNull();
});
