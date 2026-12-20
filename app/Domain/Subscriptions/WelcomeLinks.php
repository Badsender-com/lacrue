<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Models\Subscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Liens de la lettre de bienvenue (ADR 007) : adresses signées, propres à l'abonné, valables
 * jusqu'à l'effacement de l'inscription non confirmée. Elles mènent à une page avec un bouton :
 * ni l'ouverture de l'email ni la visite du lien ne confirment ou ne désinscrivent.
 *
 * Liées à la clé actuelle de l'abonné (`v`, T46), comme la désinscription et la reconfirmation :
 * un lien ne vaut que pour l'inscription qui l'a reçu, même si un numéro venait à resservir.
 * Les liens envoyés avant, sans `v`, restent valables jusqu'à leur date limite (7 jours au plus).
 */
final class WelcomeLinks
{
    public function confirm(Subscriber $subscriber): string
    {
        return URL::temporarySignedRoute('signup.confirm', $this->expiresAt($subscriber), ['subscriber' => $subscriber->id, 'v' => self::version($subscriber)]);
    }

    public function decline(Subscriber $subscriber): string
    {
        return URL::temporarySignedRoute('signup.decline', $this->expiresAt($subscriber), ['subscriber' => $subscriber->id, 'v' => self::version($subscriber)]);
    }

    public static function version(Subscriber $subscriber): string
    {
        return substr(hash('sha256', 'welcome|'.$subscriber->preferences_key), 0, 16);
    }

    /** Un lien sans `v` date d'avant T46 : sa signature et sa date limite suffisent. */
    public static function matches(Subscriber $subscriber, ?string $version): bool
    {
        return $version === null || hash_equals(self::version($subscriber), $version);
    }

    /** Fin du délai de confirmation : l'inscription est effacée ensuite (lacrue:purge-pending). */
    public function expiresAt(Subscriber $subscriber): Carbon
    {
        return $subscriber->subscribed_at->copy()->addDays((int) config('lacrue.signup.pending_days', 7));
    }
}
