{{--
    Consentement à la mesure des clics (cadre des écrits, partie 7), même texte à l'inscription et dans les réglages.
    Tout changement de ce texte passe aussi dans docs/vie-privee.md (fiche « Mesure des clics » et ligne datée).
    Paramètre : $checked.
--}}
<div class="lc-consentement">
    <p class="lc-ligne" style="margin:0;gap:8px">@include('public.partials.icon', ['name' => 'prive', 'small' => true])<span class="lc-libelle" style="color:var(--encre)">Mesure des clics</span></p>
    <label class="lc-option"><input class="lc-coche" type="checkbox" id="clicks_consent" name="clicks_consent" value="1" {{ $checked ? 'checked' : '' }} aria-describedby="clicks-hint"><span><strong>J’accepte que mes clics soient comptés <small>(facultatif)</small></strong><span id="clicks-hint">De façon anonyme : nous comptons seulement combien de visites chaque média reçoit par jour, jamais qui a cliqué ni sur quoi. Aucun suivi des ouvertures.</span></span></label>
</div>
