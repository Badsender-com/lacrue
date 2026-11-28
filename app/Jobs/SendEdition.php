<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Mail\EditionView;
use App\Domain\Reports\MonthlyLetterCounter;
use App\Enums\EditionStatus;
use App\Enums\SubscriberStatus;
use App\Mail\EditionMail;
use App\Models\Edition;
use App\Models\Subscriber;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoie une édition déjà composée et enregistrée (T22). Le débit est limité par la file
 * (`lacrue.send.per_minute`) ; un envoi en échec est marqué « failed » sur l'édition.
 * Une lettre envoyée compte pour chaque média qui y paraît (media_monthly_stats, T38).
 * La charge utile contient la vue de la lettre (adresse et liens personnels compris) jusqu'à
 * l'envoi : voir docs/vie-privee.md.
 */
final class SendEdition implements ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 3;

    public function __construct(
        public readonly int $editionId,
        public readonly ?EditionView $view = null,
        public readonly ?string $to = null,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RateLimited('editions')];
    }

    /** Relâchée par la limite de débit tant qu'il le faut, dans la limite de 6 heures. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(?MonthlyLetterCounter $letters = null): void
    {
        $letters ??= app(MonthlyLetterCounter::class);
        $edition = Edition::query()->with('subscriber')->find($this->editionId);
        if ($edition === null || $edition->status !== EditionStatus::Composed || $this->view === null || $this->to === null) {
            return; // abonné effacé entre-temps, ou déjà envoyée
        }

        // L'envoi peut attendre dans la file (limite de débit) : on revérifie l'abonné au dernier moment.
        $subscriber = $edition->subscriber;
        if ($subscriber === null || $subscriber->status !== SubscriberStatus::Active || $subscriber->paused_until?->isFuture() || $subscriber->isReconfirmationPaused()) {
            $edition->update(['status' => EditionStatus::Cancelled]);

            return;
        }

        Mail::to($this->to)->send(new EditionMail($this->view));

        // Passage à « envoyée » et lettres par média et par mois (T38) ensemble, une seule fois :
        // seule la passe qui fait passer l'édition de « composée » à « envoyée » compte la lettre.
        DB::transaction(function () use ($edition, $letters): void {
            $marked = Edition::query()->whereKey($edition->id)->where('status', EditionStatus::Composed)->update(['status' => EditionStatus::Sent]);
            if ($marked === 1) {
                $letters->recordSent($edition->id, $edition->scheduled_for);
                // Programme de bienvenue : l'encart envoyé fait passer à l'étape suivante, une seule fois.
                $step = $this->view->welcomeStep;
                if ($step !== null) {
                    Subscriber::query()->whereKey($edition->subscriber_id)->where('welcome_steps_sent', $step->rank)->increment('welcome_steps_sent');
                }
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        Edition::query()->whereKey($this->editionId)->where('status', EditionStatus::Composed)->update(['status' => EditionStatus::Failed]);
    }
}
