<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Edition;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Efface les éditions envoyées depuis plus de N jours (90 par défaut) et leurs articles : la
 * liste de ce qu'un abonné a reçu n'est gardée que le temps de vérifier la règle de sélection
 * et d'enquêter sur un problème (docs/vie-privee.md). La rotation des médias et les articles
 * parus, sans lien avec un abonné, ne sont pas concernés.
 */
final class PurgeOldEditions extends Command
{
    protected $signature = 'lacrue:purge-editions';

    protected $description = 'Efface les éditions plus anciennes que la durée de conservation (90 jours par défaut)';

    public function handle(): int
    {
        $limit = Carbon::now()->subDays(max(1, (int) config('lacrue.send.editions_retention_days', 90)));
        $count = 0;
        Edition::query()->where('scheduled_for', '<', $limit)->chunkById(500, function ($editions) use (&$count): void {
            Edition::query()->whereIn('id', $editions->modelKeys())->delete(); // articles de l'édition : suppression en cascade
            $count += $editions->count();
        });

        $this->info($count > 1 ? "{$count} éditions effacées." : "{$count} édition effacée.");

        return self::SUCCESS;
    }
}
