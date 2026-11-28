<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Models\Subscriber;
use Illuminate\Support\Facades\URL;

/**
 * Lien « Je lis toujours » (T36, ADR 018) : adresse signée, propre à l'abonné, dans le bandeau
 * des lettres et dans le dernier message après la pause. Elle mène à une page avec un bouton :
 * ni l'ouverture de l'email ni la visite du lien ne reconfirment (même règle que l'ADR 007).
 *
 * Sans date limite, comme le lien de désinscription, mais liée à la clé actuelle de l'abonné :
 * après un effacement, même si l'adresse se réinscrit (ou si SQLite redonne le même numéro),
 * l'ancien lien mène à la page « Cette inscription n'existe plus » (410).
 */
final class ReconfirmLinks
{
    public function for(Subscriber $subscriber): string
    {
        return URL::signedRoute('reconfirm', ['subscriber' => $subscriber->id, 'v' => self::version($subscriber)]);
    }

    public static function version(Subscriber $subscriber): string
    {
        return substr(hash('sha256', 'reconfirm|'.$subscriber->preferences_key), 0, 16);
    }

    public static function matches(Subscriber $subscriber, string $version): bool
    {
        return hash_equals(self::version($subscriber), $version);
    }
}
