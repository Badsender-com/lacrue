<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Subscriptions\SignupStats;
use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Efface les inscriptions non confirmées depuis plus de N jours (ADR 007) : l'abonné, ses
 * préférences et ses choix de médias. Rien n'est gardé, pas même l'adresse ; seul le
 * compteur du jour (« expirées ») augmente.
 */
final class PurgePendingSubscribers extends Command
{
    protected $signature = 'lacrue:purge-pending';

    protected $description = 'Efface les inscriptions non confirmées dans le délai (7 jours par défaut)';

    public function handle(SignupStats $stats): int
    {
        $limit = Carbon::now()->subDays((int) config('lacrue.signup.pending_days', 7));
        $count = 0;

        Subscriber::query()
            ->where('status', SubscriberStatus::Pending)
            ->where('subscribed_at', '<', $limit)
            ->chunkById(500, function ($subscribers) use (&$count): void {
                foreach ($subscribers as $subscriber) {
                    $subscriber->delete();
                    $count++;
                }
            });

        $stats->increment('expired', $count);
        $this->info($count > 1 ? "{$count} inscriptions non confirmées effacées." : "{$count} inscription non confirmée effacée.");

        return self::SUCCESS;
    }
}
