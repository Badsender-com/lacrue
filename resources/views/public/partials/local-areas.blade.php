{{-- Actualité locale, rangée par pays, tous au même niveau (ADR 048) : chaque pays a ses zones
     (régions françaises et leurs départements, provinces belges, cantons suisses, régions du Québec).
     Paramètre : $otherLocalHint, fin de la phrase d'aide de la case « médias locaux d'ailleurs ». --}}
<fieldset class="lc-groupe" id="regions" @if ($described('regions', 'regions-hint') !== '') aria-describedby="{{ $described('regions', 'regions-hint') }}" @endif>
    <legend class="lc-label">Actualité locale <small>(facultatif)</small></legend>
    <p class="lc-aide" id="regions-hint">Chaque zone choisie ajoute une rubrique locale à votre lettre. Dans une région française, vous pouvez préciser des départements : leurs médias passent en premier.</p>
    @include('public.partials.field-error', ['id' => 'regions-error', 'message' => $fieldErrors['regions']])
    @foreach ($localAreas as $country => $group)
        @php
            $isRegions = $country === 'FR';
            $chosen = $isRegions
                ? array_values(array_intersect(array_keys($group['areas']), $values['regions']))
                : array_values(array_intersect(array_keys($group['areas']), $values['subdivisions'] ?? []));
        @endphp
        <details class="lc-depliant" data-pays="{{ $country }}" @if ($chosen !== []) open @endif>
            <summary class="lc-lien lc-lien--action">{{ $group['label'] }}@if ($chosen !== []) : {{ implode(', ', array_map(fn ($k) => $group['areas'][$k]['label'], $chosen)) }}@endif @include('public.partials.icon', ['name' => 'chevron', 'small' => true])</summary>
            @if ($isRegions)
                @include('public.partials.region-choices', ['regions' => array_map(fn ($a) => $a['label'], $group['areas']), 'departments' => array_filter(array_map(fn ($a) => $a['children'], $group['areas']))])
            @else
                <div class="lc-grille-2">
                    @foreach ($group['areas'] as $code => $area)
                        <label class="lc-carte"><input class="lc-coche" type="checkbox" name="subdivisions[]" value="{{ $code }}" {{ in_array($code, $values['subdivisions'] ?? [], true) ? 'checked' : '' }}>{{ $area['label'] }}</label>
                    @endforeach
                </div>
            @endif
        </details>
    @endforeach
    <label class="lc-option"><input class="lc-coche" type="checkbox" id="other_local_media" name="other_local_media" value="1" {{ $values['other_local_media'] ? 'checked' : '' }} aria-describedby="other-local-hint"><span><strong>Aussi les médias locaux d’ailleurs</strong><span id="other-local-hint">Sans cette case, un média local n’apparaît dans vos lettres que si vous avez choisi sa zone{{ $otherLocalHint ?? '' }}.</span></span></label>
</fieldset>
