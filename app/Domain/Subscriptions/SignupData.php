<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\Frequency;

/** Ce qu'une personne a déclaré en s'inscrivant (T18), déjà validé. */
final readonly class SignupData
{
    /**
     * @param  list<string>  $sendTimes  « 07:00 », heure locale du lecteur (fuseau $timezone), triées
     * @param  list<string>  $themes  slugs, dans l'ordre du dictionnaire
     * @param  list<string>  $regions  slugs
     * @param  list<string>  $subdivisions  départements à privilégier, dans les régions choisies (ADR 038)
     * @param  string  $timezone  fuseau IANA déjà vérifié (Timezones::isAllowed), T41
     */
    public function __construct(
        public string $email,
        public Frequency $frequency,
        public array $sendTimes,
        public ?int $weeklyDay,
        public array $themes,
        public array $regions,
        public bool $excludePaywalled,
        public bool $otherLocalMedia,
        public bool $clicksConsent,
        public string $timezone = 'Europe/Paris',
        public array $subdivisions = [],
    ) {}
}
