<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôle d'un flux (ADR 033) : `feeds.role`, « letters » (collecté pour les lettres) ou « listen »
 * (podcast qui double le site : montré sur la fiche, ne crée aucun article). `articles.audio_url` :
 * adresse du fichier son de l'article, donnée par le flux qui l'a collecté ou par un flux d'écoute.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->string('role', 16)->default('letters');
        });
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('audio_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('audio_url');
        });
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }
};
