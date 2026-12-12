<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Auteurs déclarés par le flux (noms seulement, jamais d'adresse) et dépêches d'agence (ADR 040).
// Une dépêche n'entre jamais dans une lettre ; le drapeau est posé par le classement, d'après
// l'auteur ou le début de l'extrait (« Madrid (AFP) – »).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('author', 255)->nullable();
            $table->boolean('is_wire')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn(['author', 'is_wire']);
        });
    }
};
