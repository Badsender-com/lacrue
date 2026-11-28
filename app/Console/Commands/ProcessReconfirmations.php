<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Subscriptions\Reconfirmation;
use App\Domain\Subscriptions\ReconfirmationStep;
use App\Jobs\SendReconfirmationPause;
use App\Models\Subscriber;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Reconfirmation (T36, ADR 018), chaque jour : met en pause les abonnés restés sans réponse au
 * bandeau « Vous lisez toujours ? » et leur envoie, par la file, un dernier message ; efface ceux
 * qui sont en pause faute de réponse depuis le délai. Les comparaisons se font « à partir de »,
 * jamais « le jour même » : une passe manquée est rattrapée le lendemain. Relancée, elle ne fait
 * rien deux fois (chaque changement est revérifié sous verrou).
 */
final class ProcessReconfirmations extends Command
{
    protected $signature = 'lacrue:reconfirmations';

    protected $description = 'Met en pause les abonnés sans réponse à « Vous lisez toujours ? » et efface les pauses trop anciennes';

    public function handle(Reconfirmation $reconfirmation): int
    {
        $now = Carbon::now();
        $paused = 0;
        $erased = 0;

        // Seuls les abonnés à qui une lettre a posé la question, ou déjà en pause, sont concernés.
        Subscriber::query()
            ->where(fn ($q) => $q->whereNotNull('reconfirmation_asked_at')->orWhereNotNull('reconfirmation_paused_at'))
            ->chunkById(500, function ($subscribers) use ($reconfirmation, $now, &$paused, &$erased): void {
                foreach ($subscribers as $subscriber) {
                    $step = $reconfirmation->stepFor($subscriber, $now->toImmutable());
                    if ($step === ReconfirmationStep::Pause && $reconfirmation->pauseIfDue($subscriber, $now)) {
                        // Un seul message, au passage en pause : la file ne reçoit que le numéro de l'abonné.
                        SendReconfirmationPause::dispatch($subscriber->id);
                        $paused++;
                    } elseif ($step === ReconfirmationStep::Erase && $reconfirmation->eraseIfDue($subscriber, $now)) {
                        $erased++;
                    }
                }
            });

        $this->info("{$paused} ".($paused > 1 ? 'abonnés mis' : 'abonné mis').' en pause, '.$erased.' '.($erased > 1 ? 'adresses effacées' : 'adresse effacée').'.');

        return self::SUCCESS;
    }
}
