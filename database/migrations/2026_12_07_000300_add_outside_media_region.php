<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flux de rubrique « Ailleurs » d'un média local (ADR 032) : `feeds.outside_media_region`, et
 * `articles.outside_media_region`, posé quand un article arrive par un tel flux, ou y apparaît alors
 * qu'il était déjà connu par le flux principal. Le classement ne lui donne pas la région du média.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->boolean('outside_media_region')->default(false);
        });
        Schema::table('articles', function (Blueprint $table): void {
            $table->boolean('outside_media_region')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('outside_media_region');
        });
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('outside_media_region');
        });
    }
};
