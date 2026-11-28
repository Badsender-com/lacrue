<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Médias de la liste et leurs flux (docs/architecture.md, « Modèle de données »).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('website_url', 2048);
            $table->string('country', 8)->nullable();          // FR, BE, CH, QC…
            $table->string('region')->nullable();              // slug de région, pour un média local
            $table->string('network')->nullable();             // réseau (Mutu…)
            $table->boolean('has_newsletter')->default(false);
            $table->string('newsletter_url', 2048)->nullable();
            $table->string('paywall_status')->nullable();      // App\Enums\PaywallStatus, vide tant que non rempli
            $table->string('logo_url', 2048)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('media_themes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('theme');                           // slug du dictionnaire
            $table->unsignedTinyInteger('rank')->default(1);
            $table->unique(['media_id', 'theme']);
        });

        Schema::create('feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('format')->nullable();              // RSS 2.0, Atom (tel que relevé)
            $table->string('cms')->nullable();
            $table->string('default_format')->nullable();      // App\Enums\ContentFormat, si le flux est marqué podcast, vidéo…
            $table->string('audit_status')->nullable();        // App\Enums\AuditStatus
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('interval_minutes')->default(360);
            $table->timestamp('next_fetch_at')->nullable()->index();
            $table->timestamp('last_fetched_at')->nullable();
            $table->string('etag')->nullable();
            $table->string('last_modified')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->unsignedInteger('consecutive_errors')->default(0);
            $table->timestamp('last_published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('feed_fetches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->timestamp('fetched_at')->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedInteger('items_count')->default(0);
            $table->unsignedInteger('new_items_count')->default(0);
            $table->text('error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_fetches');
        Schema::dropIfExists('feeds');
        Schema::dropIfExists('media_themes');
        Schema::dropIfExists('media');
    }
};
