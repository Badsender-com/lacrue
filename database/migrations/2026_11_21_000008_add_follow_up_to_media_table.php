<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Suivi des médias (T30) : repris, à suivre (et pourquoi), ou écartés ; notes et contacts de l'équipe.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('follow_status')->nullable()->index();   // App\Enums\FollowStatus
            $table->string('follow_reason')->nullable();             // critère du diagnostic : « readable.html_page »
            $table->timestamp('follow_updated_at')->nullable();
            $table->text('excluded_reason')->nullable();             // publié avec la fiche
            $table->text('team_note')->nullable();                   // jamais publié
            $table->date('last_contacted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex(['follow_status']);
            $table->dropColumn(['follow_status', 'follow_reason', 'follow_updated_at', 'excluded_reason', 'team_note', 'last_contacted_at']);
        });
    }
};
