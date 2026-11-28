<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programme de bienvenue : nombre d'encarts déjà envoyés à l'abonné dans ses lettres planifiées
 * (ce que l'instance a envoyé, jamais ce que le lecteur a fait). Il choisit l'encart suivant et
 * disparaît avec l'abonné. Les abonnés déjà inscrits partent de zéro : ils reçoivent le programme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->unsignedTinyInteger('welcome_steps_sent')->default(0)->after('reconfirmation_paused_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->dropColumn('welcome_steps_sent');
        });
    }
};
