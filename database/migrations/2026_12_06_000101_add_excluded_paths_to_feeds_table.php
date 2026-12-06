<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Débuts de chemin d'adresse que la collecte ne reprend pas pour un flux (ADR 028), par exemple
// « /en/ » : liste JSON, vide (null) par défaut. Réglée dans l'administration et par le serveur MCP.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->text('excluded_paths')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('excluded_paths');
        });
    }
};
