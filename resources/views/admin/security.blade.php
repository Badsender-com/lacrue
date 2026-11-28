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
