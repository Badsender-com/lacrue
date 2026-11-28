<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Journal des modifications faites par l'administration, le serveur MCP ou une commande (ADR 014). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // qui ; vide pour une commande
            $table->string('source', 20);                 // admin, mcp, commande
            $table->string('action', 60);                 // media.update, feed.create, dictionary.words…
            $table->string('subject_type', 30)->nullable(); // media, feed, theme, mapping
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 200)->nullable(); // nom lisible au moment du changement
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_changes');
    }
};
