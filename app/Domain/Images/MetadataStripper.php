<?php

declare(strict_types=1);

namespace App\Domain\Images;

/**
 * Retire d'une image les métadonnées (EXIF avec l'appareil et la position GPS, XMP, IPTC,
 * commentaires, textes PNG) sans la décoder : les blocs de données sont recopiés tels quels, seuls
 * les blocs de métadonnées sont écartés. Sert quand l'extension GD manque (sinon, l'image est
 * réencodée et ne garde rien). Un fichier mal formé est refusé plutôt que recopié à moitié.
 */
final class MetadataStripper
{
    /** @throws ImageCopyFailed */
    public function strip(string $bytes, ImageType $type): string
    {
        return match ($type) {
            ImageType::Jpeg => $this->jpeg($bytes),
            ImageType::Png => $this->png($bytes),
            // Sans réencodage, une copie WebP ou GIF ne s'afficherait pas partout (Outlook) ou resterait animée.
            ImageType::Webp, ImageType::Gif => throw new ImageCopyFailed('Image '.strtoupper($type->extension()).' copiée seulement avec l’extension GD (réencodage en JPEG).'),
        };
    }

    /**
     * Orientation EXIF d'un JPEG (1 à 8 ; 1 si absente) : à appliquer avant de retirer l'EXIF,
     * sinon une photo prise au téléphone s'afficherait couchée.
     */
    public static function jpegOrientation(string $bytes): int
    {
        foreach (self::jpegSegments($bytes) as [$marker, $data]) {
            if ($marker !== 0xE1 || ! str_starts_with($data, "Exif\0\0")) {
                continue;
            }
            $tiff = substr($data, 6);
            $little = str_starts_with($tiff, 'II');
            if (! $little && ! str_starts_with($tiff, 'MM')) {
                return 1;
            }
            $u16 = static fn (int $at): int => strlen($tiff) >= $at + 2 ? (int) unpack($little ? 'v' : 'n', substr($tiff, $at, 2))[1] : 0;
            $u32 = static fn (int $at): int => strlen($tiff) >= $at + 4 ? (int) unpack($little ? 'V' : 'N', substr($tiff, $at, 4))[1] : 0;
            $ifd = $u32(4);
            $count = $u16($ifd);
            for ($i = 0; $i < min($count, 512); $i++) {
                $entry = $ifd + 2 + 12 * $i;
                if ($u16($entry) === 0x0112) {
                    $value = $u16($entry + 8);

                    return $value >= 1 && $value <= 8 ? $value : 1;
                }
            }

            return 1;
        }

        return 1;
    }

    private function jpeg(string $bytes): string
    {
        $out = "\xFF\xD8";
        foreach (self::jpegSegments($bytes, strict: true) as [$marker, $data, $raw]) {
            if ($marker === 0xDA) { // début des données de l'image : tout le reste est recopié
                $out .= $raw;

                break;
            }
            $keep = match (true) {
                $marker === 0xFE => false,                                                    // commentaire
                $marker === 0xE0 => str_starts_with($data, "JFIF\0") || str_starts_with($data, "JFXX\0"),
                $marker === 0xE2 => str_starts_with($data, "ICC_PROFILE\0"),                   // couleurs
                $marker === 0xEE => str_starts_with($data, 'Adobe'),                           // transformation des couleurs
                $marker >= 0xE1 && $marker <= 0xEF => false,                                  // EXIF, XMP, IPTC…
                default => true,
            };
            if ($keep) {
                $out .= $raw;
            }
        }

        return $out;
    }

    /**
     * Segments d'un JPEG jusqu'au début des données (SOS, inclus avec tout ce qui suit).
     *
     * @return list<array{0: int, 1: string, 2: string}> marqueur, contenu, octets bruts du segment
     *
     * @throws ImageCopyFailed en mode strict, si la structure est cassée
     */
    private static function jpegSegments(string $bytes, bool $strict = false): array
    {
        $fail = static function (string $why) use ($strict): void {
            if ($strict) {
                throw new ImageCopyFailed('JPEG mal formé ('.$why.').');
            }
        };
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            $fail('début');

            return [];
        }
        $segments = [];
        $length = strlen($bytes);
        $pos = 2;
        while ($pos < $length) {
            if ($bytes[$pos] !== "\xFF") {
                $fail('marqueur attendu');

                return $segments;
            }
            $start = $pos;
            while ($pos < $length && $bytes[$pos] === "\xFF") {
                $pos++;
            }
            if ($pos >= $length) {
                break;
            }
            $marker = ord($bytes[$pos]);
            $pos++;
            if ($marker === 0xDA) {
                $segments[] = [$marker, '', substr($bytes, $start)];

                return $segments;
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $segments[] = [$marker, '', substr($bytes, $start, $pos - $start)];

                continue;
            }
            if ($marker === 0xD9) {
                break;
            }
            if ($pos + 2 > $length) {
                $fail('segment tronqué');

                return $segments;
            }
            $size = (int) unpack('n', substr($bytes, $pos, 2))[1];
            if ($size < 2 || $pos + $size > $length) {
                $fail('longueur de segment');

                return $segments;
            }
            $segments[] = [$marker, substr($bytes, $pos + 2, $size - 2), substr($bytes, $start, $pos + $size - $start)];
            $pos += $size;
        }
        $fail('pas de données d’image');

        return $segments;
    }

    private function png(string $bytes): string
    {
        $signature = "\x89PNG\r\n\x1A\n";
        if (! str_starts_with($bytes, $signature)) {
            throw new ImageCopyFailed('PNG mal formé (début).');
        }
        $drop = ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'];
        $out = $signature;
        $length = strlen($bytes);
        $pos = 8;
        while ($pos + 12 <= $length) {
            $size = (int) unpack('N', substr($bytes, $pos, 4))[1];
            $type = substr($bytes, $pos + 4, 4);
            if ($size > $length - $pos - 12) {
                throw new ImageCopyFailed('PNG mal formé (longueur de bloc).');
            }
            if (! in_array($type, $drop, true)) {
                $out .= substr($bytes, $pos, 12 + $size);
            }
            $pos += 12 + $size;
            if ($type === 'IEND') {
                return $out;
            }
        }

        throw new ImageCopyFailed('PNG mal formé (pas de fin).');
    }
}
