<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Genre déclaré par un flux de rubrique (ADR 029) : `feeds.default_genre` (« enquete » pour le flux
 * « Enquêtes » d'un média), et `articles.declared_genre`, posé quand un article arrive par un tel
 * flux, ou y apparaît alors qu'il était déjà connu par le flux principal. Le classement le lit
 * comme une catégorie de genre : le média le dit, c'est toujours retenu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->string('default_genre', 32)->nullable();
        });
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('declared_genre', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('declared_genre');
        });
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('default_genre');
        });
    }
};
