<?php

declare(strict_types=1);

use App\Domain\Feeds\FetchPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Relève adaptative (T40, ADR 021) : où en est l'intervalle de chaque flux, et compteur d'hystérésis.
// Les flux existants gardent leur intervalle, ramené au palier le plus proche, et leur prochaine lecture :
// aucun changement brutal au déploiement.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->string('fetch_pace', 16)->nullable();             // App\Enums\FetchPace, vide avant la première lecture
            $table->unsignedSmallInteger('slower_reads')->default(0); // lectures de suite qui permettaient d'espacer
        });

        $policy = FetchPolicy::fromConfig();
        DB::table('feeds')->select(['id', 'interval_minutes'])->orderBy('id')->chunkById(500, function ($feeds) use ($policy): void {
            foreach ($feeds as $feed) {
                $snapped = $policy->snap((int) $feed->interval_minutes);
                if ($snapped !== (int) $feed->interval_minutes) {
                    DB::table('feeds')->where('id', $feed->id)->update(['interval_minutes' => $snapped]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->dropColumn(['fetch_pace', 'slower_reads']);
        });
    }
};
