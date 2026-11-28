<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Médias locaux d'autres régions (préférence déclarée) : par défaut, un média local n'entre dans la
 * lettre que si le lecteur a choisi sa région ; cochée, la case les reprend aussi dans les thèmes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriber_preferences', function (Blueprint $table) {
            $table->boolean('other_local_media')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('subscriber_preferences', function (Blueprint $table) {
            $table->dropColumn('other_local_media');
        });
    }
};
