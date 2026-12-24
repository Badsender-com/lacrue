{{-- Un média dans le centre de préférences : prioritaire, normal ou ne plus recevoir. --}}
<fieldset class="lc-reglage-media" data-media data-name="{{ mb_strtolower($item->name) }}" data-themes="{{ implode(' ', $mediaThemes[$item->id] ?? []) }}" data-region="{{ $item->region }}" data-zones="{{ implode(' ', $item->subdivisions ?? []) }}">
    <legend>{{ $item->name }}</legend>
    <div>
        <div>
            <p class="lc-aide">{{ $item->themes->map(fn ($t) => $themes[$t->theme] ?? null)->filter()->implode(', ') }}{{ $item->region ? ' · '.($regions[$item->region] ?? $item->region) : '' }}</p>
            @if ($newsletter)
                <p><a class="lc-lien" href="{{ $newsletter }}" rel="noopener noreferrer">S’abonner à son infolettre</a></p>
            @elseif ($item->feeds->first())
                <p>Pas d’infolettre : <a class="lc-lien" href="{{ $item->feeds->first()->url }}" rel="noopener noreferrer">suivre son flux RSS</a></p>
            @endif
        </div>
        <div class="lc-segments">
            @foreach ($mediaModes as $mode => $modeLabel)
                <label><input class="lc-coche" type="radio" name="media[{{ $item->id }}]" value="{{ $mode }}" {{ $choice === $mode ? 'checked' : '' }}>{{ $modeLabel }}</label>
            @endforeach
        </div>
    </div>
</fieldset>
