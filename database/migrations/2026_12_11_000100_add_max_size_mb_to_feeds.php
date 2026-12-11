<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Taille maximale d'un flux, réglée flux par flux (ADR 034) ; vide : la limite commune. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->unsignedTinyInteger('max_size_mb')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('max_size_mb');
        });
    }
};
