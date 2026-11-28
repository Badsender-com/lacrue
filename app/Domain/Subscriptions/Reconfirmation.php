<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reconfirmation (T36, ADR 018) : ce qui change en base. Le calendrier (ReconfirmationCalendar)
 * décide ; cette classe écrit, sous verrou, pour qu'un double clic ou deux passes simultanées
 * de la commande quotidienne ne fassent rien deux fois.
 *
 * Seul un clic déclaré de l'abonné reconfirme : le bouton « Je lis toujours », la reprise depuis
 * le dernier message, ou une action enregistrée dans son centre de préférences. Rien n'est déduit
 * de l'ouverture des lettres ni des clics sur les articles.
 */
final class Reconfirmation
{
    public function __construct(private readonly SignupStats $stats) {}

    public function calendar(): ReconfirmationCalendar
    {
        return ReconfirmationCalendar::fromConfig();
    }

    /** Étape de l'abonné à cet instant. */
    public function stepFor(Subscriber $subscriber, ?CarbonImmutable $now = null): ReconfirmationStep
    {
        if ($subscriber->status !== SubscriberStatus::Active) {
            return ReconfirmationStep::NotConfirmed;
        }

        return $this->calendar()->step(
            confirmedAt: $subscriber->confirmed_at?->toImmutable(),
            lastReconfirmedAt: $subscriber->last_reconfirmed_at?->toImmutable(),
            askedAt: $subscriber->reconfirmation_asked_at?->toImmutable(),
            pausedAt: $subscriber->reconfirmation_paused_at?->toImmutable(),
            voluntaryPauseUntil: $subscriber->paused_until?->toImmutable(),
            now: $now ?? CarbonImmutable::now(),
        );
    }

    /**
     * Clic déclaré de l'abonné : le calendrier repart de maintenant, le bandeau disparaît et une
     * pause faute de réponse prend fin. Sans effet sur un abonné en attente (il confirme d'abord).
     *
     * @return bool vrai si le clic répondait à une question posée (bandeau ou pause), compté une fois
     */
    public function record(Subscriber $subscriber, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        $answered = DB::transaction(function () use ($subscriber, $now): bool {
            $fresh = Subscriber::query()->lockForUpdate()->find($subscriber->id);
            if (! $fresh instanceof Subscriber || $fresh->status !== SubscriberStatus::Active) {
                return false;
            }
            $answered = $fresh->reconfirmation_asked_at !== null || $fresh->reconfirmation_paused_at !== null;
            $fresh->update([
                'last_reconfirmed_at' => $now,
                'reconfirmation_asked_at' => null,
                'reconfirmation_paused_at' => null,
            ]);
            if ($answered) {
                $this->stats->increment('reconfirmed', 1, $now);
            }

            return $answered;
        });

        $subscriber->refresh();

        return $answered;
    }

    /**
     * La question vient d'être posée dans une lettre : note la date de la première, d'où part le
     * délai avant la pause. Les lettres suivantes ne la changent pas.
     */
    public function markAsked(Subscriber $subscriber, ?Carbon $now = null): void
    {
        Subscriber::query()
            ->whereKey($subscriber->id)
            // Une date restée d'avant la dernière confirmation (déjà répondue) est remplacée.
            ->where(fn ($q) => $q->whereNull('reconfirmation_asked_at')
                ->orWhereColumn('reconfirmation_asked_at', '<', 'confirmed_at')
                ->orWhereColumn('reconfirmation_asked_at', '<', 'last_reconfirmed_at'))
            ->update(['reconfirmation_asked_at' => $now ?? Carbon::now()]);
    }

    /**
     * Met en pause un abonné resté sans réponse, si le calendrier le demande encore sous verrou.
     *
     * @return bool vrai si l'abonné vient d'être mis en pause (le dernier message est alors dû)
     */
    public function pauseIfDue(Subscriber $subscriber, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return DB::transaction(function () use ($subscriber, $now): bool {
            $fresh = Subscriber::query()->lockForUpdate()->find($subscriber->id);
            if (! $fresh instanceof Subscriber || $this->stepFor($fresh, $now->toImmutable()) !== ReconfirmationStep::Pause) {
                return false;
            }
            $fresh->update(['reconfirmation_paused_at' => $now]);
            $this->stats->increment('reconfirm_paused', 1, $now);

            return true;
        });
    }

    /**
     * Efface un abonné en pause faute de réponse depuis le délai, si le calendrier le demande
     * encore sous verrou : adresse, réglages, choix de médias et éditions (cascade).
     */
    public function eraseIfDue(Subscriber $subscriber, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return DB::transaction(function () use ($subscriber, $now): bool {
            $fresh = Subscriber::query()->lockForUpdate()->find($subscriber->id);
            if (! $fresh instanceof Subscriber || $this->stepFor($fresh, $now->toImmutable()) !== ReconfirmationStep::Erase) {
                return false;
            }
            $fresh->delete();
            $this->stats->increment('reconfirm_erased', 1, $now);

            return true;
        });
    }

    /** Date affichée dans le bandeau : sans réponse avant ce jour, les envois s'arrêtent. */
    public function pauseDate(Subscriber $subscriber, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $asked = $subscriber->reconfirmation_asked_at?->toImmutable() ?? $now ?? CarbonImmutable::now();

        return $this->calendar()->pauseFrom($asked);
    }

    /** Date d'effacement d'un abonné en pause faute de réponse ; null s'il n'est pas dans ce cas. */
    public function eraseDate(Subscriber $subscriber): ?CarbonImmutable
    {
        $paused = $subscriber->reconfirmation_paused_at?->toImmutable();

        return $paused === null ? null : $this->calendar()->eraseFrom($paused);
    }
}
