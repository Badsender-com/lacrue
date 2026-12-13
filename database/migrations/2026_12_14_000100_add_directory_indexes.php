<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index des clés étrangères lues par le diagnostic des flux (annuaire, fiches, administration).
 * PostgreSQL n'indexe pas seul une clé étrangère : sans eux, chaque sous-requête parcourt la table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_categories', function (Blueprint $table): void {
            $table->index('article_id');
        });
        Schema::table('articles', function (Blueprint $table): void {
            $table->index(['feed_id', 'published_at']);
            $table->index(['feed_id', 'first_seen_at']);
        });
        Schema::table('feed_fetches', function (Blueprint $table): void {
            $table->index(['feed_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('feed_fetches', fn (Blueprint $table) => $table->dropIndex(['feed_id', 'id']));
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex(['feed_id', 'first_seen_at']);
            $table->dropIndex(['feed_id', 'published_at']);
        });
        Schema::table('article_categories', fn (Blueprint $table) => $table->dropIndex(['article_id']));
    }
};
