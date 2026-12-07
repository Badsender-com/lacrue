<?php

declare(strict_types=1);

/* Images de test (tests/Fixtures/images), partagées par les tests de T39. */

if (! function_exists('imageFixture')) {
    function imageFixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/../../Fixtures/images/'.$name);
    }

    /** Assemble un ICO : chaque image [largeur, hauteur, octets], rangées après l'en-tête. */
    function icoOf(array $images): string
    {
        $header = "\x00\x00\x01\x00".pack('v', count($images));
        $offset = 6 + 16 * count($images);
        $entries = $data = '';
        foreach ($images as [$width, $height, $bytes]) {
            $entries .= pack('CCCCvvVV', $width % 256, $height % 256, 0, 0, 1, 32, strlen($bytes), $offset);
            $data .= $bytes;
            $offset += strlen($bytes);
        }

        return $header.$entries.$data;
    }

    /** Change les dimensions annoncées dans l'en-tête (SOF0) d'un JPEG, sans toucher aux données. */
    function jpegClaiming(int $width, int $height): string
    {
        $bytes = imageFixture('petite-exif.jpg');
        $sof = strpos($bytes, "\xFF\xC0");

        return substr_replace($bytes, pack('n', $height).pack('n', $width), $sof + 5, 4);
    }

    /** Ajoute à un JPEG un bloc EXIF avec une orientation donnée (TIFF petit-boutiste, une entrée). */
    function jpegWithOrientation(int $orientation): string
    {
        $tiff = 'II'.pack('v', 42).pack('V', 8).pack('v', 1).pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', $orientation).pack('v', 0).pack('V', 0);
        $app1 = "Exif\0\0".$tiff;
        $bytes = (string) preg_replace('/^\xFF\xD8/', '', imageFixture('photo-exif-gps.jpg'));

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.$bytes;
    }

    /**
     * PNG de test : une croix foncée (marque rouge au centre) sur un fond donné, ou transparent. Elle
     * touche les quatre bords quand $margin vaut 0, les coins restant du fond, comme un logo collé au bord.
     */
    function logoPng(int $width, int $height, int $margin, ?array $background = null, array $ink = [0x22, 0x22, 0x22], bool $mark = true): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        $fill = $background === null ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, ...$background);
        imagefill($image, 0, 0, $fill);
        imagealphablending($image, true);
        $color = imagecolorallocate($image, ...$ink);
        $cx = intdiv($width, 2);
        $cy = intdiv($height, 2);
        imagefilledrectangle($image, $margin, $cy - 5, $width - 1 - $margin, $cy + 5, $color);
        imagefilledrectangle($image, $cx - 5, $margin, $cx + 5, $height - 1 - $margin, $color);
        if ($mark) {
            imagefilledrectangle($image, $cx - 2, $cy - 2, $cx + 2, $cy + 2, imagecolorallocate($image, 0xE0, 0x20, 0x20));
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
