<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Thème déclaré par un flux, et média sur un seul sujet (ADR 043). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->string('default_theme', 60)->nullable();
        });
        Schema::table('media', function (Blueprint $table): void {
            $table->boolean('single_subject')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropColumn('default_theme');
        });
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('single_subject');
        });
    }
};
