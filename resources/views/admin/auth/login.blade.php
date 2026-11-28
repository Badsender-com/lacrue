@extends('admin.layout')

@section('title', 'Connexion')

@section('content')
    <h1>Connexion</h1>
    <form method="post" action="{{ route('login.store') }}" class="auth-box" novalidate>
        @csrf
        @if ($errors->any())
            <p class="error-text" role="alert" id="login-error">{{ $errors->first() }}</p>
        @endif
        <div class="field">
            <label for="email">Adresse email</label>
            <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus @if ($errors->any()) aria-invalid="true" aria-describedby="login-error" @endif>
        </div>
        <div class="field">
            <label for="password">Mot de passe</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button type="submit">Se connecter</button>
    </form>
    <p class="muted">Pas de compte, ou mot de passe oublié ? Un membre de l’équipe qui a accès au serveur le crée ou le réinitialise avec <span class="mono">php artisan lacrue:admin-user</span>.</p>
@endsection
