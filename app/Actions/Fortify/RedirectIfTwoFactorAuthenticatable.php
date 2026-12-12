<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Admin\TrustedBrowsers;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable as FortifyRedirect;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Étape de la connexion qui demande le second facteur (ADR 010), sauf depuis un navigateur de
 * confiance de ce compte (ADR 039). Le mot de passe est toujours vérifié d'abord ; la limite
 * d'essais de la connexion (5 par minute) s'applique avant cette étape.
 */
final class RedirectIfTwoFactorAuthenticatable extends FortifyRedirect
{
    public function __construct(StatefulGuard $guard, LoginRateLimiter $limiter, private readonly TrustedBrowsers $browsers)
    {
        parent::__construct($guard, $limiter);
    }

    /**
     * @param  Request  $request
     * @param  Closure  $next
     */
    public function handle($request, $next): mixed
    {
        $user = $this->validateCredentials($request);

        if ($user instanceof User && $user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null) {
            if ($this->browsers->enabled() && $this->browsers->recognizes($user, $request->cookie(TrustedBrowsers::COOKIE))) {
                return $next($request);
            }

            return $this->twoFactorChallengeResponse($request, $user);
        }

        // Second facteur pas encore confirmé : connexion, puis seule la page « Sécurité » (RequireTwoFactor).
        return $next($request);
    }
}
