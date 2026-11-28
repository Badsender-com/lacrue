<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rebonds et plaintes (T35) : compteurs globaux par jour, sans rien d'individuel, et jours de
 * rebond temporaire d'un abonné (effacés avec lui, et au-delà de la fenêtre de 30 jours).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_stats', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->unsignedInteger('hard_bounces')->default(0);  // adresses mortes
            $table->unsignedInteger('soft_bounces')->default(0);  // refus passagers
            $table->unsignedInteger('complaints')->default(0);    // « c'est du spam »
            $table->unsignedInteger('sender_side')->default(0);   // refus dus à l'expéditeur
            $table->unsignedInteger('erased')->default(0);        // abonnés effacés
        });

        Schema::create('subscriber_soft_bounces', function (Blueprint $table): void {
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->primary(['subscriber_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriber_soft_bounces');
        Schema::dropIfExists('delivery_stats');
    }
};
