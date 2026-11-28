<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions\Mailbox;

/** Un message de la boîte de désinscription : ses destinataires, et de quoi le retrouver. */
final readonly class IncomingMail
{
    /** @param  list<string>  $recipients  adresses en minuscules */
    public function __construct(
        public mixed $ref,
        public array $recipients,
    ) {}
}
