<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

/** Dit si un domaine peut recevoir des emails (T19). */
interface MailDomainChecker
{
    public function acceptsMail(string $domain): bool;
}
