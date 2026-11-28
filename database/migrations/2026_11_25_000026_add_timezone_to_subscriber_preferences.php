<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fuseau horaire déclaré par l'abonné (T41, ADR 022) : ses heures d'envoi et les dates de sa lettre
 * se lisent dans ce fuseau ; tout reste stocké en UTC. Les abonnés existants prennent le fuseau de
 * l'instance (Europe/Paris pour La Crue) : rien ne change pour eux.
 */
return new class extends Migration
{
    public function up(): void
    {
        $default = (string) (config('lacrue.timezone') ?: 'Europe/Paris');

        Schema::table('subscriber_preferences', function (Blueprint $table) use ($default) {
            $table->string('timezone', 64)->default($default);
        });
    }

    public function down(): void
    {
        Schema::table('subscriber_preferences', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
