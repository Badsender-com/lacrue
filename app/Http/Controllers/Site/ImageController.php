<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Images\ImageType;
use App\Domain\Images\ImageUrls;
use App\Http\Controllers\Controller;
use App\Models\ImageCopy;
use Illuminate\Http\Response;

/**
 * Sert une copie d'image (T39, ADR 019) : image de tête de la lettre, logo d'un média. Ni session,
 * ni cookie, rien de compté ni de noté : l'adresse est la même pour tous les lecteurs. Le contenu,
 * vérifié à la copie, est servi avec son type exact, sans possibilité d'être lu comme un document.
 */
final class ImageController extends Controller
{
    public function __invoke(string $hash, string $extension): Response
    {
        $type = ImageType::fromExtension($extension);
        abort_if($type === null || ! ImageUrls::isHash($hash), 404);

        $copy = ImageCopy::query()->select(['hash', 'mime_type', 'content'])->whereNotNull('content')->find($hash);
        abort_if($copy === null || $copy->type() !== $type, 404);

        $bytes = $copy->bytes();
        abort_if($bytes === '', 404);

        return response($bytes, 200, [
            'Content-Type' => $type->value,
            'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => 'inline; filename="image.'.$type->extension().'"',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => '"'.$hash.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
