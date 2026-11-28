@extends('public.layout')

@section('title', $media->name.' dans vos lettres')

@push('head')
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@include('public.partials.form-parts')

@section('content')
    <div class="lc-tete-page">
        <h1>{{ $media->name }} dans vos lettres</h1>
        @unless ($saved)
            <p class="chapo">Choisissez la place de ce média dans vos lettres. Votre choix compte quand vous cliquez sur “Enregistrer mon choix”.</p>
        @endunless
    </div>

    <div class="lc-pile lc-pile--large lc-section lc-colonne">
        @if ($saved)
            <div class="lc-message lc-message--succes" role="status">
                @include('public.partials.icon', ['name' => 'valider'])
                <div>
                    <p class="lc-message-titre">Choix enregistré : “{{ $choices[$current][0] }}”</p>
                    <p>Il s’applique à la prochaine lettre.</p>
                </div>
            </div>
        @endif

        <form method="post" action="{{ route('preferences.media', ['key' => $key, 'media' => $media->id]) }}" class="lc-pile lc-pile--large">
            <fieldset class="lc-groupe" aria-describedby="choice-hint">
                <legend class="lc-label">{{ $media->name }}</legend>
                <div class="lc-pile">
                    @foreach ($choices as $value => [$label, $hint])
                        <label class="lc-carte lc-carte--detail"><input class="lc-coche" type="radio" name="choice" value="{{ $value }}" {{ $current === $value ? 'checked' : '' }}><span><strong>{{ $label }}</strong><span>{{ $hint }}</span></span></label>
                    @endforeach
                </div>
                <p class="lc-aide" id="choice-hint">Même avec des médias prioritaires, une part de chaque lettre reste tirée au sort parmi les autres médias de vos thèmes. <a class="lc-lien" href="{{ route('rule') }}#composition">Lire la règle</a></p>
            </fieldset>
            <div><button type="submit" class="lc-bouton lc-bouton--primaire">Enregistrer mon choix</button></div>
        </form>

        <p><a class="lc-lien lc-lien--action" href="{{ route('preferences.show', ['key' => $key]) }}#media-title">Tous vos médias et vos autres réglages</a></p>
    </div>
@endsection
