@extends('public.layout')

@section('title', 'Votre première lettre arrive')
@section('sans-inscription', '1')

@php($pendingDays = (int) config('lacrue.signup.pending_days'))

@include('public.partials.page-parts')

@section('content')
    <div class="lc-tete-page">
        @include('public.partials.steps', ['current' => 2])
        <h1>C’est parti. Votre première lettre arrive</h1>
        <p class="chapo">Elle part dans les minutes qui viennent, composée selon vos choix : jugez sur pièce.</p>
    </div>

    <div class="lc-texte lc-section">
        <h2>Il reste une étape</h2>
        <p>En haut de cette première lettre, le bouton “Confirmer mon inscription” ouvre une page de ce site, où un second bouton confirme. Avant cette confirmation, nous ne vous envoyons rien d’autre. Sans confirmation au bout de {{ $pendingDays }} jours, nous effaçons votre adresse et vos choix.</p>

        <div class="lc-message lc-message--info" role="status">
            @include('public.partials.icon', ['name' => 'info'])
            <div>
                <p class="lc-message-titre">Regardez aussi dans vos indésirables</p>
                <p>{{ config('app.name') }} est toute jeune : les filtres anti-spam ne la connaissent pas encore, et rangent parfois sa lettre dans les indésirables (ou l’onglet “Promotions”). Si vous l’y trouvez, signalez-la comme “pas un spam” et ajoutez {{ config('mail.from.address') }} à vos contacts : c’est ainsi que {{ config('app.name') }} se fait une réputation, et que les lettres suivantes arrivent au bon endroit.</p>
                <p>Si cette adresse était déjà inscrite et confirmée, rien ne change : vos réglages restent ceux d’avant.</p>
            </div>
        </div>

        <h2>Une erreur dans l’adresse ?</h2>
        <p><a class="lc-lien" href="{{ route('home') }}">Inscrivez-vous de nouveau</a> avec la bonne adresse. Sans confirmation, nous effaçons l’adresse saisie par erreur au bout de {{ $pendingDays }} jours.</p>

        <p><a class="lc-lien lc-lien--action" href="{{ route('media.index') }}">Voir les médias que nous reprenons</a></p>
    </div>
@endsection
