<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Articles collectés et résultat du classement.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->string('guid', 500);                       // à défaut de guid : l'url nettoyée
            $table->text('url');                               // nettoyée des paramètres de suivi
            $table->text('title');
            $table->text('excerpt')->nullable();               // nettoyé, coupé à environ 200 caractères
            $table->text('image_url')->nullable();
            $table->string('format')->default('article');      // App\Enums\ContentFormat
            $table->timestamp('published_at')->nullable();     // date déclarée par le flux, peu fiable
            $table->timestamp('first_seen_at')->index();       // sert au tri et aux périodes d'envoi
            $table->string('paywalled')->default('unknown');   // App\Enums\Paywalled
            $table->boolean('is_investigation')->default(false);
            $table->string('language', 8)->nullable();
            $table->timestamps();

            $table->unique(['media_id', 'guid']);
        });

        Schema::create('article_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('value', 500);
            $table->string('normalized_value', 500)->index();
        });

        Schema::create('article_themes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('theme');
            $table->string('source');                          // App\Enums\ThemeSource
            $table->unsignedSmallInteger('weight')->default(1);
            $table->unique(['article_id', 'theme', 'source']);
            $table->index('theme');
        });

        Schema::create('article_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('region');
            $table->unique(['article_id', 'region']);
            $table->index('region');
        });

        Schema::create('category_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('value', 500)->nullable();          // valeur telle que vue, pour l'affichage
            $table->string('normalized_value', 500);
            $table->string('theme')->nullable();               // suggestion tant que proposée ; null si ignorée
            $table->string('status')->default('proposed');     // App\Enums\MappingStatus
            $table->unsignedInteger('articles_count')->default(0);
            $table->string('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['media_id', 'normalized_value']);
            $table->index(['status', 'articles_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_mappings');
        Schema::dropIfExists('article_places');
        Schema::dropIfExists('article_themes');
        Schema::dropIfExists('article_categories');
        Schema::dropIfExists('articles');
    }
};
