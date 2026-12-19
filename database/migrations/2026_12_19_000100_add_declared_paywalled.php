<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Statut payant déclaré (ADR 042) : `feeds.default_paywalled` (« yes » pour le flux des articles
 * réservés d'un média mixte, « no » pour un flux de brèves libres), et `articles.declared_paywalled`,
 * posé à la collecte d'après l'élément lui-même (balise accessPermission) ou, à défaut, d'après le
 * flux. Le classement le lit après les catégories du média.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->string('default_paywalled', 8)->nullable();
        });
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('declared_paywalled', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('declared_paywalled');
        });
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('default_paywalled');
        });
    }
};
