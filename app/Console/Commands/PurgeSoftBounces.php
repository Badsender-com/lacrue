<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Efface les jours de rebond temporaire sortis de la fenêtre de comptage (30 jours par défaut, T35). */
final class PurgeSoftBounces extends Command
{
    protected $signature = 'lacrue:purge-soft-bounces';

    protected $description = 'Efface les jours de rebond temporaire sortis de la fenêtre de comptage';

    public function handle(): int
    {
        $window = max(1, (int) config('lacrue.delivery.soft_bounce_window_days', 30));
        $limit = Carbon::now((string) config('lacrue.timezone'))->subDays($window)->toDateString();
        $count = DB::table('subscriber_soft_bounces')->where('day', '<=', $limit)->delete();
        $this->info($count > 1 ? "{$count} jours effacés." : "{$count} jour effacé.");

        return self::SUCCESS;
    }
}
