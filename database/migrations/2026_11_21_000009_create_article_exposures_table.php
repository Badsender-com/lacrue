<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Articles déjà parus dans une rubrique, par rythme (ADR 008) : un article de la fenêtre de fraîcheur
// passe derrière ceux qui ne sont pas encore parus. Suivi global, jamais propre à un abonné.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_exposures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('section');      // clé de rubrique : « ecologie-et-climat », « region:bretagne »
            $table->string('frequency');    // App\Enums\Frequency
            $table->timestamp('edition_at'); // date et heure de l'édition
            $table->unique(['article_id', 'section', 'frequency', 'edition_at']);
            $table->index(['section', 'frequency', 'edition_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_exposures');
    }
};
