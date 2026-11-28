<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Link;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Efface les liens comptés (/r/{code}) plus anciens que la durée de conservation (365 jours par
 * défaut). Ils ne disent rien des abonnés ; au-delà, le lien d'une vieille lettre mène à la page
 * « Ce lien n'est plus valable ». Les compteurs par média et par jour ne sont pas touchés.
 */
final class PurgeOldLinks extends Command
{
    protected $signature = 'lacrue:purge-links';

    protected $description = 'Efface les liens comptés plus anciens que la durée de conservation';

    public function handle(): int
    {
        $limit = Carbon::now((string) config('lacrue.timezone'))->subDays(max(1, (int) config('lacrue.send.links_retention_days', 365)))->toDateString();
        $count = Link::query()->whereDate('valid_on', '<', $limit)->delete();
        $this->info($count > 1 ? "{$count} liens effacés." : "{$count} lien effacé.");

        return self::SUCCESS;
    }
}
