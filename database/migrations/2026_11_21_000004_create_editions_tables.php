<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Éditions composées et rotation des médias.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('editions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_for');
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->string('status')->default('composed');     // App\Enums\EditionStatus
            $table->string('subject')->nullable();
            $table->unsignedSmallInteger('items_count')->default(0);
            $table->unsignedSmallInteger('media_count')->default(0);
            $table->timestamps();

            // Pas de double envoi si lacrue:send-due est relancée.
            $table->unique(['subscriber_id', 'scheduled_for']);
        });

        Schema::create('edition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('section');                         // rubrique : slug de thème ou de région
            $table->unsignedSmallInteger('position');
            $table->unique(['edition_id', 'article_id']);
        });

        // Une ligne par média, thème et date d'édition. La rotation lit la dernière date
        // strictement antérieure à l'édition en cours : tous les abonnés d'une même édition
        // voient donc le même ordre, quel que soit l'ordre de composition.
        Schema::create('media_exposures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('theme');
            $table->date('edition_date');
            $table->unique(['media_id', 'theme', 'edition_date']);
            $table->index(['theme', 'edition_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_exposures');
        Schema::dropIfExists('edition_items');
        Schema::dropIfExists('editions');
    }
};
