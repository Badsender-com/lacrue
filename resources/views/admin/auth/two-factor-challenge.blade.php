@extends('admin.layout')

@section('title', 'Second facteur')

@section('content')
    <h1>Second facteur</h1>
    <form method="post" action="{{ route('two-factor.login.store') }}" class="auth-box" novalidate>
        @csrf
        @if ($errors->any())
            <p class="error-text" role="alert" id="code-error">Ce code n’est pas valable. Réessayez avec le code affiché maintenant, ou un code de secours.</p>
        @endif
        <div class="field">
            <label for="code">Code à 6 chiffres de votre application d’authentification</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="6" autofocus @if ($errors->any()) aria-invalid="true" aria-describedby="code-error" @endif>
        </div>
        <details>
            <summary>Utiliser un code de secours</summary>
            <div class="field" style="margin-top: .75rem">
                <label for="recovery_code">Code de secours</label>
                <input id="recovery_code" name="recovery_code" type="text" autocomplete="off">
            </div>
        </details>
        @if ($trustDays > 0)
            <p>
                <label style="display:inline-flex;align-items:center;gap:.5rem;min-height:44px"><input type="checkbox" name="trust_browser" value="1" style="width:1.25rem;height:1.25rem"> Faire confiance à ce navigateur pendant {{ $trustDays }} jours</label><br>
                <span class="muted">Le mot de passe restera demandé. Ne cochez pas sur un ordinateur partagé.</span>
            </p>
        @endif
        <p><button type="submit">Valider</button></p>
    </form>
@endsection
