<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mesure anonyme. Aucune colonne ne doit jamais désigner un abonné (règle du concept).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('links', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();              // court, aléatoire
            $table->string('kind');                            // App\Enums\LinkKind
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $table->date('valid_on');                          // un code par article et par jour, partagé
            $table->text('target_url');
            $table->timestamps();

            $table->index(['kind', 'media_id', 'article_id', 'valid_on']);
        });

        Schema::create('click_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('newsletter_clicks')->default(0);
            $table->unique(['media_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('click_counts');
        Schema::dropIfExists('links');
    }
};
