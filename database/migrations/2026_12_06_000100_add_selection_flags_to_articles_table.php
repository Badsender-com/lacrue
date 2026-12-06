<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Articles qui n'entrent jamais dans une lettre (ADR 027) : contenu sponsorisé repéré par les mots
// du dictionnaire (liste « sponsorise »), ou article qui porte une catégorie hors sélection
// (« Vert vous parle »). Les deux drapeaux sont posés par le classement ; les articles déjà en base
// les reçoivent par `lacrue:classify --all`, après un essai à blanc.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->boolean('is_sponsored')->default(false);
            $table->boolean('in_excluded_category')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn(['is_sponsored', 'in_excluded_category']);
        });
    }
};
