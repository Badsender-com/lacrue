@if (\App\Support\BetaNotice::enabled() && ! ($hideBeta ?? false))
  {{-- Bandeau d'avertissement (T43) : latérite, texte nuit (5,1:1) --}}
  <tr><td class="beta px" style="padding: 12px 32px;">
    <p class="beta-text"><strong>{{ \App\Support\BetaNotice::lead() }}</strong> {{ \App\Support\BetaNotice::body() }} <a href="{{ \App\Support\BetaNotice::mailto() }}" class="beta-link">{{ \App\Support\BetaNotice::email() }}</a>.</p>
  </td></tr>
@endif
