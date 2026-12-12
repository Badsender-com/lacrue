<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Admin\TrustedBrowsers;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/** Mot de passe ou second facteur changé : les navigateurs de confiance du compte sont oubliés (ADR 039). */
final class ForgetTrustedBrowsersOnCredentialChange
{
    public function __construct(private readonly TrustedBrowsers $browsers) {}

    public function handle(PasswordUpdatedViaController|PasswordReset|TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled $event): void
    {
        if ($event->user instanceof User) {
            $this->browsers->revokeAll($event->user);
        }
    }
}
