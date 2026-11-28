<?php

declare(strict_types=1);

namespace App\Domain\Images;

/**
 * Vérifie, sur les octets seuls, qu'un fichier est une image acceptée (JPEG, PNG, WebP, GIF) :
 * signature du format, en-tête lisible par getimagesizefromstring, dimensions raisonnables.
 * L'en-tête Content-Type du serveur n'est jamais cru. Refuse le SVG et tout document texte, et une
 * image aux dimensions démesurées (une « bombe » de quelques Ko qui demanderait des Go à décoder).
 */
final class ImageInspector
{
    public function __construct(
        private readonly int $maxPixels = 40_000_000,
        private readonly int $maxSide = 12_000,
    ) {}

    /** @throws ImageCopyFailed */
    public function inspect(string $bytes): ImageInfo
    {
        if ($bytes === '') {
            throw new ImageCopyFailed('Fichier vide.');
        }
        $start = ltrim(substr($bytes, 0, 512), "\xEF\xBB\xBF \t\r\n");
        if (str_starts_with($start, '<') || stripos($start, '<svg') !== false) {
            throw new ImageCopyFailed('SVG ou document texte refusé : seules les images JPEG, PNG, WebP et GIF sont copiées.');
        }

        $size = @getimagesizefromstring($bytes);
        if ($size === false) {
            throw new ImageCopyFailed('Ce fichier n’est pas une image lisible.');
        }
        $type = ImageType::fromImagetype((int) $size[2]);
        if ($type === null) {
            throw new ImageCopyFailed('Format d’image refusé : seules les images JPEG, PNG, WebP et GIF sont copiées.');
        }
        if (! $type->matchesSignature($bytes)) {
            throw new ImageCopyFailed('Le début du fichier ne correspond pas à son format.');
        }

        $width = (int) $size[0];
        $height = (int) $size[1];
        if ($width < 1 || $height < 1) {
            throw new ImageCopyFailed('Dimensions de l’image illisibles.');
        }
        if ($width > $this->maxSide || $height > $this->maxSide || $width * $height > $this->maxPixels) {
            throw new ImageCopyFailed("Image démesurée ({$width} × {$height} pixels).");
        }

        return new ImageInfo($type, $width, $height, $type === ImageType::Gif && self::gifFrames($bytes) > 1);
    }

    /**
     * Nombre d'images d'un GIF, en parcourant ses blocs (en-tête, palettes, extensions, images).
     * Un fichier tronqué ou mal formé compte ce qui a été lu jusque-là.
     */
    public static function gifFrames(string $bytes): int
    {
        $length = strlen($bytes);
        if ($length < 13) {
            return 0;
        }
        $pos = 13;
        $flags = ord($bytes[10]);
        if (($flags & 0x80) !== 0) {
            $pos += 3 * (2 ** (($flags & 0x07) + 1));
        }

        $frames = 0;
        while ($pos < $length) {
            $block = ord($bytes[$pos]);
            if ($block === 0x3B) { // fin du fichier
                break;
            }
            if ($block === 0x21) { // extension : étiquette puis sous-blocs
                $pos = self::skipSubBlocks($bytes, $pos + 2);
            } elseif ($block === 0x2C) { // image
                if ($pos + 10 > $length) {
                    break;
                }
                $frames++;
                $local = ord($bytes[$pos + 9]);
                $pos += 10;
                if (($local & 0x80) !== 0) {
                    $pos += 3 * (2 ** (($local & 0x07) + 1));
                }
                $pos = self::skipSubBlocks($bytes, $pos + 1); // taille minimale du code LZW, puis données
            } else {
                break;
            }
            if ($pos < 0) {
                break;
            }
        }

        return $frames;
    }

    /** Saute une suite de sous-blocs (longueur, données) jusqu'au bloc vide ; -1 si le fichier s'arrête avant. */
    private static function skipSubBlocks(string $bytes, int $pos): int
    {
        $length = strlen($bytes);
        while ($pos < $length) {
            $size = ord($bytes[$pos]);
            $pos++;
            if ($size === 0) {
                return $pos;
            }
            $pos += $size;
        }

        return -1;
    }
}
