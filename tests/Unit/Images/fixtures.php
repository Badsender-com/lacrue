<?php

declare(strict_types=1);

/* Images de test (tests/Fixtures/images), partagées par les tests de T39. */

if (! function_exists('imageFixture')) {
    function imageFixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/../../Fixtures/images/'.$name);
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
}
