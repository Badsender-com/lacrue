<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\RedirectIfTwoFactorAuthenticatable;
use App\Actions\Fortify\UpdateUserPassword;
use App\Domain\Admin\TrustedBrowsers;
use App\Http\Responses\TwoFactorLoginResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;

/** Connexion à l'administration (ADR 010) : vues en français, essais limités, navigateurs de confiance (ADR 039). */
final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le second facteur est sauté depuis un navigateur de confiance du compte ; la case
        // « Faire confiance à ce navigateur » pose le cookie après un second facteur réussi.
        $this->app->scoped(RedirectsIfTwoFactorAuthenticatable::class, fn ($app) => $app->make(RedirectIfTwoFactorAuthenticatable::class));
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        Fortify::loginView(fn () => view('admin.auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('admin.auth.two-factor-challenge', ['trustDays' => app(TrustedBrowsers::class)->days()]));
        Fortify::confirmPasswordView(fn () => view('admin.auth.confirm-password'));

        // 5 essais par minute pour une même adresse depuis une même IP ; 5 codes par minute par connexion.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip())));
        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(5)
            ->by((string) $request->session()->get('login.id')));
    }
}
