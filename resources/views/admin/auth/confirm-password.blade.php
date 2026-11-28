@extends('admin.layout')

@section('title', 'Confirmer le mot de passe')

@section('content')
    <h1>Confirmer le mot de passe</h1>
    <p>Pour modifier la sécurité du compte, confirmez d’abord votre mot de passe.</p>
    <form method="post" action="{{ route('password.confirm.store') }}" class="auth-box" novalidate>
        @csrf
        @if ($errors->any())
            <p class="error-text" role="alert" id="confirm-error">{{ $errors->first() }}</p>
        @endif
        <div class="field">
            <label for="password">Mot de passe</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required autofocus @if ($errors->any()) aria-invalid="true" aria-describedby="confirm-error" @endif>
        </div>
        <button type="submit">Confirmer</button>
    </form>
@endsection
