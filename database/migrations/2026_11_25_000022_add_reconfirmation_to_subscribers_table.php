<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconfirmation (T36, ADR 018). `last_reconfirmed_at` existe depuis la création de la table.
 * - reconfirmation_asked_at : première lettre qui a porté le bandeau « Vous lisez toujours ? »
 *   (ce que l'instance a envoyé, jamais ce que le lecteur a fait) ; le délai de pause part de là.
 * - reconfirmation_paused_at : pause pour non-réponse, distincte de la pause volontaire
 *   (paused_until) ; l'effacement se compte depuis cette date.
 * Compteurs du jour, sans rien d'individuel : reconfirmations, pauses, effacements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->timestamp('reconfirmation_asked_at')->nullable()->after('last_reconfirmed_at');
            $table->timestamp('reconfirmation_paused_at')->nullable()->after('reconfirmation_asked_at');
            $table->index('reconfirmation_asked_at');
            $table->index('reconfirmation_paused_at');
        });

        Schema::table('signup_stats', function (Blueprint $table): void {
            $table->unsignedInteger('reconfirmed')->default(0);       // « Je lis toujours » ou reprise après la pause
            $table->unsignedInteger('reconfirm_paused')->default(0);  // pauses faute de réponse
            $table->unsignedInteger('reconfirm_erased')->default(0);  // adresses effacées après la pause
        });
    }

    public function down(): void
    {
        Schema::table('signup_stats', function (Blueprint $table): void {
            $table->dropColumn(['reconfirmed', 'reconfirm_paused', 'reconfirm_erased']);
        });

        Schema::table('subscribers', function (Blueprint $table): void {
            $table->dropIndex(['reconfirmation_asked_at']);
            $table->dropIndex(['reconfirmation_paused_at']);
            $table->dropColumn(['reconfirmation_asked_at', 'reconfirmation_paused_at']);
        });
    }
};
