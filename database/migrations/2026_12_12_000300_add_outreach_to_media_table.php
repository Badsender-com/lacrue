<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prise de contact avec les médias, suivi interne jamais publié : ce qu'on veut leur dire en
 * priorité, et la page de contact ou l'adresse générique que le média publie lui-même.
 * Rien sur les personnes : noms, adresses nominatives et échanges restent hors de La Crue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->text('outreach_note')->nullable();
            $table->string('contact_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn(['outreach_note', 'contact_url']);
        });
    }
};
