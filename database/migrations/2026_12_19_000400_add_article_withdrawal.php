<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Article retiré à la main par l'équipe : en double, ou devenu introuvable (ADR 045). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawn_reason', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn(['withdrawn_at', 'withdrawn_reason']);
        });
    }
};
