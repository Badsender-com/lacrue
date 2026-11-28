<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ce qu'on a observé dans le flux à sa dernière lecture complète (T29) : sert au diagnostic.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->json('observation')->nullable();
            $table->timestamp('observed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->dropColumn(['observation', 'observed_at']);
        });
    }
};
