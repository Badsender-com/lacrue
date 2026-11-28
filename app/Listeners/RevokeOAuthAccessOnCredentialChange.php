<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Admin\OAuthAccess;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/** Mot de passe ou second facteur changé : les accès MCP du compte sont retirés (ADR 015). */
final class RevokeOAuthAccessOnCredentialChange
{
    public function __construct(private readonly OAuthAccess $access) {}

    public function handle(PasswordUpdatedViaController|PasswordReset|TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled $event): void
    {
        if ($event->user instanceof User) {
            $this->access->revoke($event->user, reason: 'mcp.revoke_all', label: 'changement de mot de passe ou de second facteur');
        }
    }
}
