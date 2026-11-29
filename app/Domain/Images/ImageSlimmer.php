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
 * - Un logo (ImagePurpose::Logo) est en plus recadré sur son contenu et entouré d'une marge
 *   (LogoFrame), puis réencodé en PNG ; une icône (ImagePurpose::Icon) est réduite à 256 px et
 *   réencodée en PNG avec sa transparence. Aucun des deux ne garde de métadonnée.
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

    /** Côté maximal d'une icône copiée. */
    public const ICON_SIZE = 256;

    /** @throws ImageCopyFailed */
    public function slim(string $bytes, ImageInfo $info, ImagePurpose $purpose = ImagePurpose::Article): SlimImage
    {
        if ($this->gd && $this->gdReads($info->type)) {
            return $this->reencode($bytes, $info, $purpose);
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

    private function reencode(string $bytes, ImageInfo $info, ImagePurpose $purpose): SlimImage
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
        if ($purpose === ImagePurpose::Icon) {
            return $this->icon($source);
        }
        if ($purpose === ImagePurpose::Logo) {
            // Réduit d'abord (le recadrage lit chaque pixel), puis cadré ; le cadre est réduit à son tour s'il déborde.
            [$fitWidth, $fitHeight] = ImageDimensions::fit(imagesx($source), imagesy($source), $this->maxWidth);
            $source = LogoFrame::apply(self::flatten($source, $fitWidth, $fitHeight));
        }
        $width = imagesx($source);
        $height = imagesy($source);
        [$targetWidth, $targetHeight] = ImageDimensions::fit($width, $height, $this->maxWidth);

        $target = self::flatten($source, $targetWidth, $targetHeight);
        unset($source);
        if ($purpose === ImagePurpose::Logo) {
            return new SlimImage(self::encodePng($target), ImageType::Png, $targetWidth, $targetHeight);
        }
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

    /** L'image réduite à la taille voulue, posée sur le fond de la lettre (la transparence disparaît). */
    private static function flatten(GdImage $source, int $targetWidth, int $targetHeight): GdImage
    {
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $target instanceof GdImage) {
            throw new ImageCopyFailed('Réduction impossible.');
        }
        imagefill($target, 0, 0, (int) imagecolorallocate($target, ...self::BACKGROUND));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, imagesx($source), imagesy($source));

        return $target;
    }

    /** Icône : réduite à ICON_SIZE de côté au plus, transparence gardée. */
    private function icon(GdImage $source): SlimImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::ICON_SIZE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $target instanceof GdImage) {
            throw new ImageCopyFailed('Réduction impossible.');
        }
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return new SlimImage(self::encodePng($target), ImageType::Png, $targetWidth, $targetHeight);
    }

    private static function encodePng(GdImage $image): string
    {
        ob_start();
        $ok = imagepng($image, null, 9);
        $png = (string) ob_get_clean();
        if (! $ok || $png === '') {
            throw new ImageCopyFailed('Réencodage impossible.');
        }

        return $png;
    }

    private function gdReads(ImageType $type): bool
    {
        $flag = match ($type) {
            ImageType::Jpeg => IMG_JPG,
            ImageType::Png => IMG_PNG,
            ImageType::Webp => IMG_WEBP,
            ImageType::Gif => IMG_GIF,
        };

        return (imagetypes() & $flag) !== 0 && (imagetypes() & IMG_JPG) !== 0 && (imagetypes() & IMG_PNG) !== 0;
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
