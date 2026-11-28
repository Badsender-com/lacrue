<?php

declare(strict_types=1);

namespace App\Domain\Images;

use GdImage;

/**
 * Allège une image avant de la garder (ADR 019).
 *
 * - Avec l'extension GD : décodée (première image d'un GIF animé), remise droite d'après son
 *   orientation EXIF, réduite à 1040 px de large au plus, posée sur le fond de la lettre (pour les
 *   images transparentes) et réencodée en JPEG progressif. Le JPEG réencodé ne garde aucune
 *   métadonnée (EXIF, GPS, XMP, commentaires).
 * - Sans GD : seuls un JPEG ou un PNG déjà légers (300 Ko par défaut) sont gardés, métadonnées
 *   retirées sans décoder l'image ; sinon, pas de copie, donc pas d'image dans la lettre.
 */
final class ImageSlimmer
{
    /** Fond de la feuille de la lettre (resources/views/mail/edition.css, .sheet). */
    private const BACKGROUND = [0xFF, 0xFF, 0xFF];

    private readonly bool $gd;

    public function __construct(
        private readonly MetadataStripper $stripper = new MetadataStripper,
        ?bool $gd = null,
        private readonly int $maxWidth = ImageDimensions::MAX_WIDTH,
        private readonly int $quality = 80,
        private readonly int $maxOriginalBytes = 300 * 1024,
    ) {
        $this->gd = ($gd ?? true) && extension_loaded('gd');
    }

    public function usesGd(): bool
    {
        return $this->gd;
    }

    /** @throws ImageCopyFailed */
    public function slim(string $bytes, ImageInfo $info): SlimImage
    {
        if ($this->gd && $this->gdReads($info->type)) {
            return $this->reencode($bytes, $info);
        }

        return $this->keepOriginal($bytes, $info);
    }

    private function keepOriginal(string $bytes, ImageInfo $info): SlimImage
    {
        if ($info->animated) {
            throw new ImageCopyFailed('GIF animé : copié seulement avec l’extension GD (première image).');
        }
        if (strlen($bytes) > $this->maxOriginalBytes) {
            throw new ImageCopyFailed(sprintf('Image trop lourde pour être gardée sans l’extension GD (%d Ko, %d Ko au plus).', intdiv(strlen($bytes), 1024), intdiv($this->maxOriginalBytes, 1024)));
        }
        $clean = $this->stripper->strip($bytes, $info->type);

        return new SlimImage($clean, $info->type, $info->width, $info->height);
    }

    private function reencode(string $bytes, ImageInfo $info): SlimImage
    {
        // Mémoire nécessaire au décodage (4 octets par pixel et une marge) : mieux vaut refuser
        // une image que faire tomber la commande sur la limite de PHP.
        $needed = $info->width * $info->height * 6 + ImageDimensions::MAX_WIDTH * ImageDimensions::MAX_WIDTH * 5;
        $limit = self::memoryLimit();
        if ($limit !== null && memory_get_usage() + $needed > $limit) {
            throw new ImageCopyFailed("Image trop grande pour être réduite ({$info->width} × {$info->height} pixels).");
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            throw new ImageCopyFailed('Image illisible au décodage.');
        }
        if ($info->type === ImageType::Jpeg) {
            $source = self::orient($source, MetadataStripper::jpegOrientation($bytes));
        }
        $width = imagesx($source);
        $height = imagesy($source);
        [$targetWidth, $targetHeight] = ImageDimensions::fit($width, $height, $this->maxWidth);

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $target instanceof GdImage) {
            throw new ImageCopyFailed('Réduction impossible.');
        }
        imagefill($target, 0, 0, (int) imagecolorallocate($target, ...self::BACKGROUND));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        unset($source);
        imageinterlace($target, true);
        ob_start();
        $ok = imagejpeg($target, null, $this->quality);
        $jpeg = (string) ob_get_clean();
        unset($target);
        if (! $ok || $jpeg === '') {
            throw new ImageCopyFailed('Réencodage impossible.');
        }

        return new SlimImage($jpeg, ImageType::Jpeg, $targetWidth, $targetHeight);
    }

    private function gdReads(ImageType $type): bool
    {
        $flag = match ($type) {
            ImageType::Jpeg => IMG_JPG,
            ImageType::Png => IMG_PNG,
            ImageType::Webp => IMG_WEBP,
            ImageType::Gif => IMG_GIF,
        };

        return (imagetypes() & $flag) !== 0 && (imagetypes() & IMG_JPG) !== 0;
    }

    /** Applique l'orientation EXIF (1 à 8) : rotation, puis miroir s'il le faut. */
    private static function orient(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270, // imagerotate tourne dans le sens inverse des aiguilles d'une montre
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated instanceof GdImage) {
                $image = $rotated;
            }
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private static function memoryLimit(): ?int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return null;
        }
        $value = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
