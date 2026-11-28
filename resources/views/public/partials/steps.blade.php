{{-- Étapes du parcours d'inscription (cadre des écrits, partie 6). Paramètre : $current (1, 2 ou 3). --}}
@php($steps = ['Inscription', 'Confirmation', 'Lettres suivantes'])
<div class="lc-etapes">
    <p class="lc-libelle" id="etapes-titre">Étape {{ $current }} sur {{ count($steps) }}</p>
    <ol aria-labelledby="etapes-titre">
        @foreach ($steps as $i => $step)
            <li @if ($i + 1 < $current) class="est-fait" @elseif ($i + 1 === $current) aria-current="step" @endif>{{ $step }}</li>
        @endforeach
    </ol>
</div>
