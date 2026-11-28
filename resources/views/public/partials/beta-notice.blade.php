@if (\App\Support\BetaNotice::enabled())
{{-- Bandeau d'avertissement (T43) : latérite, texte nuit (5,1:1), comme dans la lettre --}}
<div class="lc-beta" role="note">
    <p class="lc-conteneur"><strong>{{ \App\Support\BetaNotice::lead() }}</strong> {{ \App\Support\BetaNotice::body() }} <a href="{{ \App\Support\BetaNotice::mailto() }}">{{ \App\Support\BetaNotice::email() }}</a>.</p>
</div>
@endif
