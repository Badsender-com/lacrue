<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Feedback;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Efface les retours des testeurs plus anciens que la durée de conservation (180 jours par défaut). */
final class PurgeOldFeedback extends Command
{
    protected $signature = 'lacrue:purge-feedback';

    protected $description = 'Efface les retours des testeurs plus anciens que la durée de conservation';

    public function handle(): int
    {
        $count = Feedback::query()->where('created_at', '<', Carbon::now()->subDays(max(1, (int) config('lacrue.feedback.retention_days', 180))))->delete();
        $this->info($count > 1 ? "{$count} retours effacés." : "{$count} retour effacé.");

        return self::SUCCESS;
    }
}
