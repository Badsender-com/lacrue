<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AdminChange;
use Illuminate\Console\Command;

/** Efface les lignes du journal des modifications plus anciennes que la durée de conservation. */
final class PurgeOldAdminChanges extends Command
{
    protected $signature = 'lacrue:purge-admin-changes';

    protected $description = 'Efface le journal des modifications au-delà de sa durée de conservation';

    public function handle(): int
    {
        $days = max(1, (int) config('lacrue.admin_journal.retention_days'));
        $deleted = AdminChange::query()->where('created_at', '<', now()->subDays($days))->delete();
        $this->info("{$deleted} lignes du journal effacées (plus de {$days} jours).");

        return self::SUCCESS;
    }
}
