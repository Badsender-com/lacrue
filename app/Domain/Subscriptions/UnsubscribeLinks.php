<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Models\Subscriber;
use Illuminate\Support\Facades\URL;

/**
 * Lien de désinscription des éditions (T23) : adresse signée, sans date d'expiration (une
 * lettre ancienne doit pouvoir servir à se désinscrire), mais liée à la clé actuelle de
 * l'abonné : après une désinscription, la clé change et les anciens liens ne valent plus,
 * y compris si l'adresse se réinscrit.
 */
final class UnsubscribeLinks
{
    public function for(Subscriber $subscriber): string
    {
        return URL::signedRoute('unsubscribe', ['subscriber' => $subscriber->id, 'v' => self::version($subscriber)]);
    }

    public static function version(Subscriber $subscriber): string
    {
        return substr(hash('sha256', 'unsubscribe|'.$subscriber->preferences_key), 0, 16);
    }

    public static function matches(Subscriber $subscriber, string $version): bool
    {
        return hash_equals(self::version($subscriber), $version);
    }
}
