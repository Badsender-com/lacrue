<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Compteurs du jour de l'inscription (T20) : des nombres, jamais une personne. */
final class SignupStats
{
    public const COLUMNS = ['signups', 'confirmed', 'expired', 'welcome_unsubscribes', 'reconfirmed', 'reconfirm_paused', 'reconfirm_erased'];

    public function increment(string $column, int $by = 1, ?Carbon $now = null): void
    {
        if (! in_array($column, self::COLUMNS, true)) {
            throw new InvalidArgumentException("Compteur inconnu : {$column}");
        }
        if ($by <= 0) {
            return;
        }

        $day = ($now ?? Carbon::now())->copy()->setTimezone((string) config('lacrue.timezone'))->toDateString();
        DB::table('signup_stats')->insertOrIgnore(['day' => $day]);
        DB::table('signup_stats')->where('day', $day)->increment($column, $by);
    }
}
