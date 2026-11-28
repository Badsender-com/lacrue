{{--
    Résumé des erreurs en tête de formulaire (design system) : un lien vers chaque champ.
    Paramètres : $fieldErrors (clé => message ou null), $labels (clé => nom du champ), $anchors (clé => id du champ, sinon la clé).
    Le script du formulaire y place le focus au chargement.
--}}
@php($found = array_filter($fieldErrors))
@if ($found !== [])
<div class="lc-message lc-message--erreur" role="alert" aria-labelledby="summary-title" tabindex="-1" id="summary">
    @include('public.partials.icon', ['name' => 'info'])
    <div>
        <h2 class="lc-message-titre" id="summary-title">Il reste {{ count($found) > 1 ? count($found).' points à corriger' : 'un point à corriger' }}</h2>
        <ol>
            @foreach ($found as $key => $message)
                <li><a class="lc-lien" href="#{{ $anchors[$key] ?? $key }}">{{ $labels[$key] }}</a> : {{ $message }}</li>
            @endforeach
        </ol>
    </div>
</div>
@endif
