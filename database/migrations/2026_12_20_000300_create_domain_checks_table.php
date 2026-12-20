<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Réputation des domaines vers lesquels renvoient les lettres (T37, ADR 047). Aucune donnée personnelle. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_checks', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 253)->unique();
            $table->json('listed_on')->nullable();          // listes qui inscrivent le domaine, vide s'il est sain
            $table->timestamp('checked_at')->nullable();    // dernière vérification complète
            $table->timestamp('failed_at')->nullable();     // dernière vérification où une liste n'a pas répondu
            $table->timestamp('listed_since')->nullable();  // depuis quand il est inscrit, pour l'administration
            $table->timestamp('seen_at');                   // dernière fois qu'un article, un site ou une infolettre y renvoyait
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_checks');
    }
};
