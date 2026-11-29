<?php

declare(strict_types=1);

use App\Domain\Images\ImageCopyFailed;
use App\Domain\Images\ImageInspector;
use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageSlimmer;
use App\Domain\Images\ImageType;
use App\Domain\Images\LogoFrame;
use App\Domain\Images\MetadataStripper;
use App\Domain\Images\SlimImage;

require_once __DIR__.'/fixtures.php';

function slimLogo(string $png): SlimImage
{
    return (new ImageSlimmer(new MetadataStripper))->slim($png, (new ImageInspector)->inspect($png), ImagePurpose::Logo);
}

/** @return array{int, int, int, int} */
function marginsOf(string $bytes): array
{
    $margins = LogoFrame::margins(imagecreatefromstring($bytes));
    expect($margins)->not->toBeNull();

    return $margins;
}

it('entoure d’une marge régulière un logo collé au bord, comme celui d’À bâbord !', function (): void {
    $result = slimLogo(logoPng(215, 70, 0, background: [0xFF, 0xFF, 0xFF]));
    [$left, $top, $right, $bottom] = marginsOf($result->bytes);

    expect($result->type)->toBe(ImageType::Png)
        ->and($left)->toBeGreaterThanOrEqual(LogoFrame::MIN_MARGIN)
        ->and(abs($left - $right))->toBeLessThanOrEqual(1)
        ->and(abs($top - $bottom))->toBeLessThanOrEqual(1)
        ->and(abs($left - $top))->toBeLessThanOrEqual(1)
        ->and($left)->toBe((int) round(70 * LogoFrame::MARGIN_SHARE));
});

it('pose un logo transparent sur du blanc, avec la même marge', function (): void {
    $result = slimLogo(logoPng(300, 100, 0));
    [$left, $top, $right, $bottom] = marginsOf($result->bytes);
    $corner = imagecolorat(imagecreatefromstring($result->bytes), 0, 0);

    expect($corner & 0xFFFFFF)->toBe(0xFFFFFF)->and($left)->toBe($top)->and($right)->toBe($bottom)->and($left)->toBe(25);
});

it('ramène à la marge voulue un logo noyé dans le vide', function (): void {
    $result = slimLogo(logoPng(600, 400, 150, background: [0xFF, 0xFF, 0xFF]));
    [$left, $top] = marginsOf($result->bytes);

    expect($left)->toBe(25)->and($top)->toBe(25)->and($result->width)->toBe(300 + 50)->and($result->height)->toBe(100 + 50);
});

it('garde le fond d’un logo sur aplat foncé, marge comprise', function (): void {
    $result = slimLogo(logoPng(200, 80, 0, background: [0x10, 0x20, 0x60], ink: [0xFF, 0xFF, 0xFF]));
    $rgb = imagecolorat(imagecreatefromstring($result->bytes), 0, 0);

    expect($rgb & 0xFFFFFF)->toBe(0x102060);
    marginsOf($result->bytes);
});

it('prend pour marge la couleur du fond, pas celle d’un bord abîmé par la compression JPEG', function (): void {
    // Aplat rouge comme le logo d'Alternatives économiques, dont chaque coin a dérivé de quelques teintes.
    $image = imagecreatetruecolor(200, 100);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 232, 49, 51));
    imagefilledrectangle($image, 40, 30, 160, 70, (int) imagecolorallocate($image, 255, 255, 255));
    foreach ([[0, 0, [230, 56, 57]], [199, 0, [230, 71, 68]], [0, 99, [233, 55, 55]], [199, 99, [228, 68, 70]]] as [$x, $y, $c]) {
        imagesetpixel($image, $x, $y, (int) imagecolorallocate($image, ...$c));
    }
    // Et la première rangée de pixels, plus claire tout autour, comme dans le vrai fichier.
    imagerectangle($image, 0, 0, 199, 99, (int) imagecolorallocate($image, 232, 55, 56));

    $framed = LogoFrame::apply($image);

    expect(imagecolorat($framed, 0, 0) & 0xFFFFFF)->toBe(0xE83133)
        ->and(LogoFrame::margins($framed))->toBe([10, 10, 10, 10]);
});

it('refuse un logo clair sur fond transparent, invisible sur du blanc', function (): void {
    slimLogo(logoPng(200, 80, 0, ink: [0xFF, 0xFF, 0xFF], mark: false));
})->throws(ImageCopyFailed::class, 'Logo invisible');

it('copie un favicon en PNG carré de 256 px au plus, transparence gardée', function (): void {
    $png = logoPng(512, 512, 100);
    $result = (new ImageSlimmer(new MetadataStripper))->slim($png, (new ImageInspector)->inspect($png), ImagePurpose::Icon);
    $image = imagecreatefromstring($result->bytes);
    $alpha = (imagecolorat($image, 0, 0) >> 24) & 0x7F;

    expect($result->type)->toBe(ImageType::Png)->and($result->width)->toBe(256)->and($result->height)->toBe(256)->and($alpha)->toBe(127);
});
