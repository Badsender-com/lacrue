<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Clics par média sur 7 et 30 jours (T25) : des nombres par média et par jour, rien d'individuel. */
final class ClickStatsController extends Controller
{
    public function __invoke(): View
    {
        $today = Carbon::now((string) config('lacrue.timezone'))->startOfDay();
        $since7 = $today->copy()->subDays(6)->toDateString();
        $since30 = $today->copy()->subDays(29)->toDateString();

        $totals = DB::table('click_counts')
            ->where('date', '>=', $since30)
            ->groupBy('media_id')
            ->selectRaw('media_id,
                sum(case when date >= ? then clicks else 0 end) as clicks_7,
                sum(case when date >= ? then newsletter_clicks else 0 end) as newsletter_7,
                sum(clicks) as clicks_30,
                sum(newsletter_clicks) as newsletter_30', [$since7, $since7])
            ->get()
            ->keyBy('media_id');

        $names = Media::query()->whereIn('id', $totals->keys())->pluck('name', 'id');
        $rows = $totals->map(fn (object $t): array => [
            'name' => (string) ($names[$t->media_id] ?? '?'),
            'clicks_7' => (int) $t->clicks_7, 'newsletter_7' => (int) $t->newsletter_7,
            'clicks_30' => (int) $t->clicks_30, 'newsletter_30' => (int) $t->newsletter_30,
        ])->sortBy([['clicks_30', 'desc'], ['name', 'asc']])->values()->all();

        return view('admin.clicks', [
            'rows' => $rows,
            'sum' => static fn (string $key): int => array_sum(array_column($rows, $key)),
        ]);
    }
}
