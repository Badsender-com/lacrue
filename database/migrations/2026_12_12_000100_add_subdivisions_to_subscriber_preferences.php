<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Départements à privilégier dans la rubrique locale d'un lecteur (ADR 038). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriber_preferences', function (Blueprint $table): void {
            $table->json('subdivisions')->nullable()->after('regions');
        });
    }

    public function down(): void
    {
        Schema::table('subscriber_preferences', function (Blueprint $table): void {
            $table->dropColumn('subdivisions');
        });
    }
};
