<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Efface les entrées expirées du cache quand il est en base (CACHE_STORE=database). Les limites de débit
 * y gardent une empreinte de l'adresse IP (inscription, retours, connexion, pages limitées) ; Laravel
 * n'efface une entrée expirée que si on la relit : sans cette purge, elle resterait sans fin.
 */
final class PurgeExpiredCache extends Command
{
    protected $signature = 'lacrue:purge-cache';

    protected $description = 'Efface les entrées expirées du cache en base (empreintes d’IP des limites de débit)';

    public function handle(): int
    {
        $store = (string) config('cache.default');
        if (config("cache.stores.{$store}.driver") !== 'database') {
            $this->info('Cache hors de la base : rien à effacer.');

            return self::SUCCESS;
        }

        $connection = config("cache.stores.{$store}.connection");
        $table = (string) config("cache.stores.{$store}.table", 'cache');
        $count = DB::connection(is_string($connection) ? $connection : null)
            ->table($table)
            ->where('expiration', '<=', time())
            ->delete();
        $this->info($count > 1 ? "{$count} entrées effacées." : "{$count} entrée effacée.");

        return self::SUCCESS;
    }
}
