{{-- Régions de l'actualité locale, et sous chacune les départements à privilégier (ADR 038).
     Sans JavaScript, chaque région montre son dépliant ; avec, il n'apparaît que sous une région cochée. --}}
<div class="lc-grille-2">
    @foreach ($regions as $slug => $label)
        @php
            $regionDepartments = $departments[$slug] ?? [];
            $chosenDepartments = array_values(array_intersect(array_keys($regionDepartments), $values['subdivisions'] ?? []));
        @endphp
        <div class="lc-region">
            <label class="lc-carte"><input class="lc-coche" type="checkbox" name="regions[]" value="{{ $slug }}" {{ in_array($slug, $values['regions'], true) ? 'checked' : '' }}>{{ $label }}</label>
            @if ($regionDepartments !== [])
                <details class="lc-affiner" data-affiner="{{ $slug }}" @if ($chosenDepartments !== []) open @endif>
                    <summary class="lc-lien lc-lien--action" data-affiner-resume>{{ $chosenDepartments === [] ? 'Toute la région · préciser des départements' : 'En priorité : '.implode(', ', array_map(fn ($c) => $regionDepartments[$c], $chosenDepartments)) }}</summary>
                    <fieldset class="lc-affiner-liste">
                        <legend>Leurs médias passent en premier dans la rubrique {{ $label }}.</legend>
                        @foreach ($regionDepartments as $code => $name)
                            <label class="lc-pastille"><input class="lc-coche" type="checkbox" name="subdivisions[]" value="{{ $code }}" data-nom="{{ $name }}" {{ in_array($code, $chosenDepartments, true) ? 'checked' : '' }}>{{ $name }}</label>
                        @endforeach
                    </fieldset>
                </details>
            @endif
        </div>
    @endforeach
</div>
