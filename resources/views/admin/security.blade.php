@extends('admin.layout')

@section('title', 'Sécurité du compte')

@push('styles')
<style>
    .qr { background: #fff; display: inline-block; padding: .75rem; border: 1px solid var(--rule); }
    .qr svg { display: block; width: 12rem; height: 12rem; }
    .codes { columns: 2; max-width: 22rem; padding-left: 1.2rem; }
    section { margin: 2rem 0; max-width: 40rem; }
</style>
@endpush

@section('content')
    <h1>Sécurité du compte</h1>
    <p class="muted">{{ $user->name }} · {{ $user->email }}</p>

    @if (session('status') === 'password-updated')
        <p class="status" role="status">Mot de passe changé.</p>
    @elseif (is_string(session('status')) && str_contains(session('status'), ' '))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif

    <section aria-labelledby="two-factor-title">
        <h2 id="two-factor-title">Second facteur</h2>
        @if (! $enabled)
            <p>Le second facteur est obligatoire pour accéder à l’administration. Il vous faut une application d’authentification sur votre téléphone (par exemple Aegis, FreeOTP ou celle de votre gestionnaire de mots de passe).</p>
            <form method="post" action="{{ route('two-factor.enable') }}">
                @csrf
                <button type="submit">Activer le second facteur</button>
            </form>
        @elseif (! $confirmed)
            <p>1. Dans votre application d’authentification, ajoutez un compte en scannant ce code, ou en saisissant la clé.</p>
            <div class="qr" role="img" aria-label="Code QR à scanner avec l’application d’authentification">{!! $qrCode !!}</div>
            <p>Clé : <span class="mono">{{ $secret }}</span></p>
            <p>2. Saisissez le code à 6 chiffres que l’application affiche.</p>
            <form method="post" action="{{ route('two-factor.confirm') }}" class="auth-box" novalidate>
                @csrf
                @if ($errors->confirmTwoFactorAuthentication->any())
                    <p class="error-text" role="alert" id="confirm-code-error">Ce code n’est pas valable : vérifiez l’heure du téléphone et réessayez.</p>
                @endif
                <div class="field">
                    <label for="code">Code à 6 chiffres</label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required @if ($errors->confirmTwoFactorAuthentication->any()) aria-invalid="true" aria-describedby="confirm-code-error" @endif>
                </div>
                <button type="submit">Confirmer</button>
            </form>
        @else
            <p>Le second facteur est actif.</p>
            @if ($recoveryCodes)
                <p><strong>Codes de secours</strong>, à garder en lieu sûr (gestionnaire de mots de passe) : chacun sert une fois si vous n’avez plus votre téléphone. Ils ne seront plus affichés.</p>
                <ul class="codes mono">
                    @foreach ($recoveryCodes as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
            @endif
            <form method="post" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                @csrf
                <button type="submit" class="secondary">Créer de nouveaux codes de secours</button>
            </form>
        @endif
    </section>

    @if ($confirmed)
        <section aria-labelledby="password-title">
            <h2 id="password-title">Changer le mot de passe</h2>
            <form method="post" action="{{ route('user-password.update') }}" class="auth-box" novalidate>
                @csrf
                @method('PUT')
                @if ($errors->updatePassword->any())
                    <div class="errors" role="alert"><ul>@foreach ($errors->updatePassword->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="field">
                    <label for="current_password">Mot de passe actuel</label>
                    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                </div>
                <div class="field">
                    <label for="new_password">Nouveau mot de passe <span class="muted">(12 caractères au moins)</span></label>
                    <input id="new_password" name="password" type="password" autocomplete="new-password" minlength="12" required>
                </div>
                <div class="field">
                    <label for="password_confirmation">Nouveau mot de passe, une seconde fois</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
                <button type="submit">Changer le mot de passe</button>
            </form>
        </section>

        <section aria-labelledby="browsers-title">
            <h2 id="browsers-title">Navigateurs de confiance</h2>
            @if ($trustDays > 0)
                <p>Depuis un navigateur de confiance, le mot de passe suffit pour vous connecter pendant {{ $trustDays }} jours ; ailleurs, le code du second facteur est demandé. Pour en ajouter un, cochez la case sous le code lors de la connexion. Changer le mot de passe ou le second facteur les oublie tous.</p>
            @else
                <p>Cette instance demande le second facteur à chaque connexion.</p>
            @endif
            @if ($trustedBrowsers->isEmpty())
                <p>Aucun navigateur de confiance.</p>
            @else
                <ul>
                    @foreach ($trustedBrowsers as $browser)
                        <li>
                            <strong>{{ $browser->label }}</strong>@if ($browser->id === $currentBrowser) (ce navigateur)@endif,
                            depuis le {{ $browser->created_at->setTimezone('Europe/Paris')->format('d/m/Y') }},
                            @if ($browser->last_used_at) dernière connexion le {{ $browser->last_used_at->setTimezone('Europe/Paris')->format('d/m/Y à H:i') }}, @endif
                            jusqu’au {{ $browser->expires_at->setTimezone('Europe/Paris')->format('d/m/Y') }}
                            <form method="post" action="{{ route('admin.security.browser.forget', $browser->id) }}" style="display:inline">
                                @csrf
                                <button type="submit" class="secondary">Oublier</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <form method="post" action="{{ route('admin.security.browsers.forget') }}">
                    @csrf
                    <button type="submit">Oublier tous les navigateurs</button>
                </form>
            @endif
        </section>

        <section aria-labelledby="mcp-title">
            <h2 id="mcp-title">Accès par Claude (serveur MCP)</h2>
            <p>Pour administrer {{ config('lacrue.instance_name') }} depuis Claude (claude.ai, Claude Desktop ou Claude Code), ajoutez un connecteur avec cette adresse, puis autorisez-le avec ce compte :</p>
            <p class="mono" style="overflow-wrap:anywhere"><strong>{{ $mcpUrl }}</strong></p>
            <p class="muted">Claude peut alors lire et modifier les médias, les flux, les thèmes et les mots du dictionnaire, jamais les abonnés. Chaque modification est notée à votre nom dans le journal.</p>
            @if ($mcpClients->isEmpty())
                <p>Aucun accès autorisé avec ce compte.</p>
            @else
                <ul>
                    @foreach ($mcpClients as $access)
                        <li>
                            <strong>{{ $access['client']?->name ?? 'Client inconnu' }}</strong>, autorisé le {{ \Illuminate\Support\Carbon::parse($access['last'])->setTimezone('Europe/Paris')->format('d/m/Y à H:i') }}
                            <form method="post" action="{{ route('admin.security.revoke', $access['client']?->getKey() ?? '0') }}" style="display:inline">
                                @csrf
                                <button type="submit">Retirer l’accès</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
@endsection
