@extends('public.layout')

@section('title', $alreadyConfirmed ? 'Inscription déjà confirmée' : 'Confirmer mon inscription')
@section('sans-inscription', '1')

@include('public.partials.page-parts')

@section('content')
    @if ($alreadyConfirmed)
        <div class="lc-tete-page">
            @include('public.partials.steps', ['current' => 3])
            <h1>Inscription déjà confirmée</h1>
            <p class="chapo">Vos lettres arrivent selon vos réglages. Pour les changer, utilisez le lien “Personnaliser ma lettre”, en haut de chaque lettre.</p>
        </div>
        <p class="lc-sorties"><a class="lc-lien lc-lien--action" href="{{ route('media.index') }}">Voir les médias que nous reprenons</a></p>
    @else
        <div class="lc-tete-page">
            @include('public.partials.steps', ['current' => 2])
            <h1>Confirmer mon inscription</h1>
            <p class="chapo">Un clic sur ce bouton, et vous recevez les lettres suivantes, selon les réglages choisis à l’inscription.</p>
        </div>
        <div class="lc-action">
            <form method="post" action="{{ $action }}">
                <button type="submit" class="lc-bouton lc-bouton--primaire">Confirmer mon inscription</button>
            </form>
            <p class="lc-aide">Sans confirmation, nous effaçons votre adresse et vos choix {{ (int) config('lacrue.signup.pending_days') }} jours après l’inscription. Vous pouvez changer vos réglages ou vous désinscrire depuis chaque lettre.</p>
        </div>
    @endif
@endsection
