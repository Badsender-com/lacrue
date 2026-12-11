<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le rôle d'un flux (lettres ou écoute, ADR 033) devient un interrupteur « Hors lettres » (ADR 035) :
 * un flux d'écoute est un flux hors lettres. Ajout de « liens plateforme », tenu par la collecte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->boolean('outside_letters')->default(false);
            $table->boolean('platform_links')->default(false);
        });
        DB::table('feeds')->where('role', 'listen')->update(['outside_letters' => true]);
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->string('role', 16)->default('letters');
        });
        DB::table('feeds')->where('outside_letters', true)->update(['role' => 'listen']);
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn(['outside_letters', 'platform_links']);
        });
    }
};
