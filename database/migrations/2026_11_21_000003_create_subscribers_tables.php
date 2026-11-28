<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Abonnés et réglages. Préférences déclarées, jamais déduites.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('status')->default('active');       // App\Enums\SubscriberStatus
            $table->string('preferences_key', 64)->unique();   // jeton du centre de préférences, sans mot de passe
            $table->timestamp('subscribed_at');
            $table->string('signup_ip', 45)->nullable();       // purgée après N jours
            $table->boolean('clicks_consent')->default(false);
            $table->timestamp('paused_until')->nullable();
            $table->timestamp('last_reconfirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscriber_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('frequency');                       // App\Enums\Frequency
            $table->json('send_times');                        // ["07:00", "18:30"], heure de Paris
            $table->unsignedTinyInteger('weekly_day')->nullable(); // 1 = lundi … 7 = dimanche (ISO 8601)
            $table->json('themes');                            // slugs, dans l'ordre du lecteur
            $table->json('countries');
            $table->json('regions');
            $table->json('formats');
            $table->boolean('investigations_only')->default(false);
            $table->boolean('exclude_paywalled')->default(false);
            $table->unsignedSmallInteger('max_items')->default(20);
            $table->timestamps();
        });

        Schema::create('subscriber_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('mode');                            // App\Enums\SubscriberMediaMode
            $table->unique(['subscriber_id', 'media_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriber_media');
        Schema::dropIfExists('subscriber_preferences');
        Schema::dropIfExists('subscribers');
    }
};
