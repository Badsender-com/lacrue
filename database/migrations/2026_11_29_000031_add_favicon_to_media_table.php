<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Favicon d'un média (copié comme une icône, pour un usage futur dans la lettre), et nouvelle copie
 * des logos : ils sont désormais recadrés et entourés d'une marge (LogoFrame). Les anciennes copies
 * sont effacées ; lacrue:cache-images les refait dans les minutes qui suivent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->string('favicon_url', 2048)->nullable();
        });

        $logos = DB::table('media')->whereNotNull('logo_url')->pluck('logo_url')
            ->map(static fn (string $url): string => hash('sha256', trim($url)))->all();
        foreach (array_chunk($logos, 500) as $hashes) {
            DB::table('image_copies')->whereIn('hash', $hashes)->delete();
        }
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('favicon_url');
        });
    }
};
