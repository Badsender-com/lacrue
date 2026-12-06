<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi interne des revues de fiche : résultat de la vérification d'indépendance, date de cette
 * vérification, date de la dernière revue. Jamais publié ; le détail va dans team_note.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->string('independence_status')->nullable()->index();   // App\Enums\IndependenceStatus ; null : pas encore vérifié
            $table->date('independence_checked_at')->nullable();
            $table->date('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropIndex(['independence_status']);
            $table->dropColumn(['independence_status', 'independence_checked_at', 'reviewed_at']);
        });
    }
};
