<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Images d'articles qui ne sont pas des adresses web (espaces réservés « data: » des
 * chargements différés, par exemple), lues avant que FeedParser ne les écarte.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('articles')
            ->whereNotNull('image_url')
            ->where('image_url', 'not like', 'http://%')
            ->where('image_url', 'not like', 'https://%')
            ->update(['image_url' => null]);
    }

    public function down(): void
    {
        // Rien à restaurer : ces adresses n'étaient pas des images affichables.
    }
};
