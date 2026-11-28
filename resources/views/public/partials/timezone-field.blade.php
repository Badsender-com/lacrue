{{--
    Fuseau horaire (T41, ADR 022) : une liste ordinaire, utilisable au clavier, sans script.
    Rien n'est lu du navigateur ni de l'adresse IP : laissé sur la première option, le fuseau suit
    la région d'outre-mer ou le pays cochés, sinon celui de l'instance.
    Paramètres : $values, $timezones, $otherTimezones (liste complète, ou [] pour ne pas la proposer), $timezoneError.
--}}
@php
    $instanceZoneLabel = \App\Domain\Subscriptions\Timezones::shortLabel(\App\Domain\Subscriptions\Timezones::instance());
    $current = (string) ($values['timezone'] ?? '');
@endphp
<div class="lc-groupe">
    <label for="timezone" class="lc-label">Fuseau horaire des heures d’envoi</label>
    <span class="lc-select">
        <select id="timezone" name="timezone" class="lc-champ" aria-describedby="{{ trim(($timezoneError ? 'timezone-error ' : '').'timezone-hint') }}" @if ($timezoneError) aria-invalid="true" @endif>
            <option value="" {{ $current === '' ? 'selected' : '' }}>Selon les régions et territoires cochés ({{ $instanceZoneLabel }} par défaut)</option>
            <optgroup label="Fuseaux proposés">
                @foreach ($timezones as $zone => $label)
                    <option value="{{ $zone }}" {{ $current === $zone ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </optgroup>
            @if ($otherTimezones !== [])
                <optgroup label="Autre fuseau (nom international)">
                    @foreach ($otherTimezones as $zone)
                        <option value="{{ $zone }}" {{ $current === $zone ? 'selected' : '' }}>{{ str_replace('_', ' ', $zone) }}</option>
                    @endforeach
                </optgroup>
            @endif
        </select>
        @include('public.partials.icon', ['name' => 'chevron', 'small' => true])
    </span>
    @include('public.partials.field-error', ['id' => 'timezone-error', 'message' => $timezoneError])
    <p class="lc-aide" id="timezone-hint">Les heures choisies sont celles de ce fuseau, changements d’heure compris. Laissé sur la première option, le fuseau est celui de la région d’outre-mer ou du seul pays coché, sinon l’{{ $instanceZoneLabel }}. Nous ne lisons ni votre adresse IP ni les réglages de votre appareil.@if ($otherTimezones === []) D’autres fuseaux sont proposés dans vos réglages, après l’inscription.@endif</p>
</div>
