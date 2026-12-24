<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une inscription (T18). L'abonné naît « en attente » : rien ne part avant sa
 * confirmation, sauf la lettre de bienvenue qui la demande (ADR 007, T20).
 *
 * Une adresse confirmée (active ou en pause) n'est pas modifiée, et la réponse au visiteur est
 * la même que pour une nouvelle adresse : le formulaire ne permet pas de savoir qui est
 * inscrit. Une adresse en attente depuis moins de 24 heures n'est pas modifiée non plus (pas
 * de seconde lettre de bienvenue, ADR 007) ; au-delà, ou désinscrite, elle repart en attente
 * avec les nouveaux choix et reçoit une lettre de bienvenue.
 */
final class Signup
{
    public const KEY_BYTES = 32;

    public function __construct(private readonly SignupStats $stats) {}

    /** @return Subscriber|null l'abonné à qui envoyer la lettre de bienvenue ; null s'il n'y a rien à envoyer */
    public function register(SignupData $data, ?Carbon $now = null): ?Subscriber
    {
        $now ??= Carbon::now();

        try {
            return $this->registerInTransaction($data, $now);
        } catch (UniqueConstraintViolationException) {
            return null; // même adresse envoyée deux fois au même instant (double clic) : la première suffit
        }
    }

    private function registerInTransaction(SignupData $data, Carbon $now): ?Subscriber
    {
        return DB::transaction(function () use ($data, $now): ?Subscriber {
            $subscriber = Subscriber::query()->where('email', $data->email)->lockForUpdate()->first();
            if ($subscriber instanceof Subscriber && ! $this->mayWelcome($subscriber, $now)) {
                return null;
            }

            $subscriber ??= new Subscriber(['email' => $data->email]);
            $subscriber->fill([
                'status' => SubscriberStatus::Pending,
                'preferences_key' => bin2hex(random_bytes(self::KEY_BYTES)),
                'subscribed_at' => $now,
                'confirmed_at' => null,
                'clicks_consent' => $data->clicksConsent,
                'paused_until' => null,
                'last_reconfirmed_at' => null,
                'reconfirmation_asked_at' => null,
                'reconfirmation_paused_at' => null,
            ])->save();

            $subscriber->preferences()->updateOrCreate([], [
                'frequency' => $data->frequency,
                'send_times' => $data->sendTimes,
                'weekly_day' => $data->weeklyDay,
                'themes' => $data->themes,
                'countries' => $data->countries,
                'regions' => $data->regions,
                'subdivisions' => $data->subdivisions === [] ? null : $data->subdivisions,
                'formats' => [],
                'investigations_only' => false,
                'exclude_paywalled' => $data->excludePaywalled,
                'other_local_media' => $data->otherLocalMedia,
                'max_items' => (int) config('lacrue.signup.default_max_items', 20),
                'timezone' => Timezones::isAllowed($data->timezone) ? $data->timezone : Timezones::instance(),
            ]);

            // Les choix par média se font dans le centre de préférences, plus à l'inscription.
            $subscriber->mediaChoices()->delete();

            $this->stats->increment('signups', 1, $now);

            return $subscriber;
        });
    }

    private function mayWelcome(Subscriber $subscriber, Carbon $now): bool
    {
        return match ($subscriber->status) {
            SubscriberStatus::Unsubscribed => true,
            SubscriberStatus::Pending => $subscriber->subscribed_at->lte($now->copy()->subHours((int) config('lacrue.signup.welcome_cooldown_hours', 24))),
            default => false,
        };
    }
}
