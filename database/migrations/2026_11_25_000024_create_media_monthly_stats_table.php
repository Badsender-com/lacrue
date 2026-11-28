<?php

declare(strict_types=1);

use App\Domain\Reports\ReportMonth;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rapport mensuel aux médias (T38, ADR 020) : nombre de lettres envoyées où chaque média est
 * paru, par mois local. Les éditions sont effacées après quelques semaines ; ce total reste.
 * Aucune colonne ne désigne un abonné. Repris une fois des éditions envoyées encore gardées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_monthly_stats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('month', 7);                        // « 2026-11 », heure de l'instance
            $table->unsignedInteger('letters')->default(0);
            $table->unique(['media_id', 'month']);
            $table->index('month');
        });

        $timezone = (string) config('lacrue.timezone');
        $totals = [];
        DB::table('editions')->where('status', 'sent')->select(['id', 'scheduled_for'])->orderBy('id')
            ->chunk(500, function ($editions) use (&$totals, $timezone): void {
                $months = [];
                foreach ($editions as $edition) {
                    $months[(int) $edition->id] = ReportMonth::fromInstant(Carbon::parse((string) $edition->scheduled_for, 'UTC'), $timezone)->key();
                }
                $pairs = DB::table('edition_items')
                    ->join('articles', 'articles.id', '=', 'edition_items.article_id')
                    ->whereIn('edition_items.edition_id', array_keys($months))
                    ->distinct()
                    ->get(['edition_items.edition_id', 'articles.media_id']);
                foreach ($pairs as $pair) {
                    $key = (int) $pair->media_id.'|'.$months[(int) $pair->edition_id];
                    $totals[$key] = ($totals[$key] ?? 0) + 1;
                }
            });

        $rows = [];
        foreach ($totals as $key => $letters) {
            [$mediaId, $month] = explode('|', $key);
            $rows[] = ['media_id' => (int) $mediaId, 'month' => $month, 'letters' => $letters];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('media_monthly_stats')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('media_monthly_stats');
    }
};
