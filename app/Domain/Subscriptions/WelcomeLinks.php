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
 */
final class WelcomeLinks
{
    public function confirm(Subscriber $subscriber): string
    {
        return URL::temporarySignedRoute('signup.confirm', $this->expiresAt($subscriber), ['subscriber' => $subscriber->id]);
    }

    public function decline(Subscriber $subscriber): string
    {
        return URL::temporarySignedRoute('signup.decline', $this->expiresAt($subscriber), ['subscriber' => $subscriber->id]);
    }

    /** Fin du délai de confirmation : l'inscription est effacée ensuite (lacrue:purge-pending). */
    public function expiresAt(Subscriber $subscriber): Carbon
    {
        return $subscriber->subscribed_at->copy()->addDays((int) config('lacrue.signup.pending_days', 7));
    }
}
