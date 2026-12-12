<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Navigateurs de confiance de l'administration (ADR 039) : après un second facteur réussi, un
 * navigateur peut sauter cette étape pendant N jours. Seule l'empreinte (SHA-256) du jeton est
 * gardée ; le jeton lui-même n'existe que dans le cookie du navigateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_browsers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64);
            // Libellé grossier (« Firefox · Linux ») pour reconnaître le navigateur dans la liste.
            $table->string('label', 60);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_browsers');
    }
};
