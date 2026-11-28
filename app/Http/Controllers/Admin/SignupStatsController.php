<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Compteurs de l'inscription par jour (T20). La part des désinscriptions depuis la lettre de
 * bienvenue et celle des expirations, rapportées aux inscriptions, signalent un formulaire
 * utilisé pour inscrire des tiers.
 */
final class SignupStatsController extends Controller
{
    public function __invoke(): View
    {
        $since = Carbon::now((string) config('lacrue.timezone'))->subDays(29)->toDateString();
        $rows = DB::table('signup_stats')->where('day', '>=', $since)->orderByDesc('day')->get()
            ->map(fn (object $row): array => [
                'day' => Carbon::parse((string) $row->day)->locale('fr')->isoFormat('ddd D MMM'),
                'signups' => (int) $row->signups,
                'confirmed' => (int) $row->confirmed,
                'expired' => (int) $row->expired,
                'welcome_unsubscribes' => (int) $row->welcome_unsubscribes,
                'reconfirmed' => (int) $row->reconfirmed,
                'reconfirm_paused' => (int) $row->reconfirm_paused,
                'reconfirm_erased' => (int) $row->reconfirm_erased,
            ])->all();

        // Reconfirmation (T36), seulement les jours où il s'est passé quelque chose.
        $reconfirm = array_values(array_filter($rows, static fn (array $row): bool => $row['reconfirmed'] + $row['reconfirm_paused'] + $row['reconfirm_erased'] > 0));

        $totals = ['signups' => 0, 'confirmed' => 0, 'expired' => 0, 'welcome_unsubscribes' => 0];
        foreach ($rows as $row) {
            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $row[$key];
            }
        }

        // Rebonds et plaintes (T35), par jour.
        $delivery = DB::table('delivery_stats')->where('day', '>=', $since)->orderByDesc('day')->get()
            ->map(fn (object $row): array => [
                'day' => Carbon::parse((string) $row->day)->locale('fr')->isoFormat('ddd D MMM'),
                'hard_bounces' => (int) $row->hard_bounces,
                'soft_bounces' => (int) $row->soft_bounces,
                'complaints' => (int) $row->complaints,
                'sender_side' => (int) $row->sender_side,
                'erased' => (int) $row->erased,
            ])->all();

        return view('admin.signups', [
            'delivery' => $delivery,
            'reconfirm' => $reconfirm,
            'reconfirmPaused' => Subscriber::query()->where('status', SubscriberStatus::Active)->whereNotNull('reconfirmation_paused_at')->count(),
            'rows' => $rows,
            'totals' => $totals,
            'share' => static fn (int $part, int $whole): string => $whole === 0 ? '·' : round(100 * $part / $whole).' %',
            'pending' => Subscriber::query()->where('status', SubscriberStatus::Pending)->count(),
            'active' => Subscriber::query()->receivingEditions()->count(),
        ]);
    }
}
