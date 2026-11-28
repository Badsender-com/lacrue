<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bienvenue qui confirme (ADR 007) : un abonné naît « en attente » (status = pending)
 * et confirmed_at est rempli quand il confirme. Statut par défaut : pending.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->string('status')->default('pending')->change();
            $table->timestamp('confirmed_at')->nullable()->after('subscribed_at');
            $table->index(['status', 'subscribed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->dropIndex(['status', 'subscribed_at']);
            $table->dropColumn('confirmed_at');
            $table->string('status')->default('active')->change();
        });
    }
};
