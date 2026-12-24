{{-- Pays des médias, proposés à l'inscription comme dans les préférences, par ordre alphabétique (ADR 048),
     avec le nombre de médias repris de chacun. Un pays sans média n'est pas proposé, sauf s'il était déjà choisi. --}}
<fieldset class="lc-groupe" id="territoires" @if ($described('countries', 'countries-hint') !== '') aria-describedby="{{ $described('countries', 'countries-hint') }}" @endif>
    <legend class="lc-label">Médias de quels pays ? <small>(facultatif)</small></legend>
    <p class="lc-aide" id="countries-hint">Sans case cochée, vous recevez les médias de tous les pays. Les médias internationaux sont toujours repris, comme les médias locaux des zones que vous choisissez plus bas.</p>
    @include('public.partials.field-error', ['id' => 'countries-error', 'message' => $fieldErrors['countries']])
    <div class="lc-grille-2">
        @foreach ($countries as $slug => $label)
            @php($count = $countryCounts[$slug] ?? 0)
            @if ($count > 0 || in_array($slug, $values['countries'], true))
                <label class="lc-carte lc-carte--detail"><input class="lc-coche" type="checkbox" name="countries[]" value="{{ $slug }}" {{ in_array($slug, $values['countries'], true) ? 'checked' : '' }}><span><strong>{{ $label }}</strong><span>{{ $count }} {{ $count > 1 ? 'médias' : 'média' }}</span></span></label>
            @endif
        @endforeach
    </div>
</fieldset>
