@extends('public.layout')

@section('title', 'Autoriser un accès à l’administration')

@push('styles')
<style>
    .consent { background: var(--fond-accent); box-shadow: inset 0 0 0 1px var(--bord-carte); padding: 1.5rem; max-width: 36rem; }
    .consent dl { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1rem; margin: 1rem 0; }
    .consent dt { font-weight: 700; }
    .consent dd { margin: 0; overflow-wrap: anywhere; }
    .consent ul { margin: .5rem 0 1rem; }
    .actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
    .actions form { margin: 0; }
    .actions button { min-height: 44px; font: 600 17px/1.2 var(--font-titre); padding: .6rem 1.2rem; border: 2px solid var(--encre); cursor: pointer; }
    .approve { background: var(--action); color: var(--encre-sur-action); border-color: var(--action) !important; }
    .deny { background: transparent; color: var(--encre); }
    .warning { border-left: 4px solid var(--erreur); padding-left: .75rem; }
</style>
@endpush

@section('content')
    <h1>Autoriser un accès</h1>
    <div class="consent">
        <p><strong>{{ $client->name }}</strong> demande à administrer {{ config('lacrue.instance_name') }} en votre nom, par le serveur MCP.</p>
        <dl>
            <dt>Compte</dt><dd>{{ $user->name }} ({{ $user->email }})</dd>
            @php($redirectUri = request()->query('redirect_uri', $client->redirect_uris[0] ?? null))
            @if ($redirectUri)<dt>Retour vers</dt><dd>{{ $redirectUri }}</dd>@endif
        </dl>
        <p>Il pourra :</p>
        <ul>
            <li>lire les médias, leurs flux, leurs thèmes, le dictionnaire et le journal des modifications ;</li>
            <li>ajouter et modifier des médias et des flux, régler les thèmes et les mots du dictionnaire, après un essai qui montre ce qui changerait.</li>
        </ul>
        <p>Il ne pourra rien lire des abonnés ni rien envoyer. Chaque modification est notée à votre nom dans le journal.</p>
        <p class="warning">N’autorisez que si vous venez de connecter {{ config('lacrue.instance_name') }} à Claude vous-même. L’accès se retire dans l’administration (« Sécurité »).</p>

        <div class="actions">
            <form method="post" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="approve">Autoriser</button>
            </form>
            <form method="post" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="deny">Refuser</button>
            </form>
        </div>
    </div>
@endsection
