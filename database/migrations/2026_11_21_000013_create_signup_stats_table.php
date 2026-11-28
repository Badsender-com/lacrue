<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compteurs globaux de l'inscription, par jour (heure de Paris), sans rien d'individuel
 * (ADR 007, T20) : un pic de désinscriptions depuis la lettre de bienvenue ou d'expirations
 * signale un formulaire utilisé pour inscrire des tiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_stats', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->unsignedInteger('signups')->default(0);              // lettres de bienvenue envoyées
            $table->unsignedInteger('confirmed')->default(0);
            $table->unsignedInteger('expired')->default(0);              // effacées après 7 jours sans confirmation
            $table->unsignedInteger('welcome_unsubscribes')->default(0); // « Je n'ai rien demandé »
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_stats');
    }
};
