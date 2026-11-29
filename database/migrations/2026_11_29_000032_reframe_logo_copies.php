<?php

declare(strict_types=1);

use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageUrls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nouvelle copie des logos : LogoFrame lit désormais la couleur du fond sur un anneau à 2 pixels du
 * bord (médiane), au lieu d'un coin. Les copies faites avant, dont la marge pouvait trancher sur
 * l'aplat d'un JPEG, sont effacées ; la copie immédiate ou lacrue:cache-images les refait.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hashes = DB::table('media')->whereNotNull('logo_url')->pluck('logo_url')
            ->map(static fn (string $url): string => ImageUrls::hash($url, ImagePurpose::Logo))->all();
        foreach (array_chunk($hashes, 500) as $chunk) {
            DB::table('image_copies')->whereIn('hash', $chunk)->delete();
        }
    }

    public function down(): void
    {
        // Les copies se refont d'elles-mêmes : rien à restaurer.
    }
};
