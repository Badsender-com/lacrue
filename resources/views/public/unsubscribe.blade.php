@extends('public.layout')

@section('title', 'Me désinscrire')

@push('head')
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@include('public.partials.page-parts')

@section('content')
    <div class="lc-tete-page">
        <h1>Me désinscrire</h1>
        <p class="chapo">Un clic sur ce bouton, et vous ne recevez plus de lettre. Nous effaçons votre adresse et vos réglages.</p>
    </div>
    <div class="lc-action">
        <form method="post" action="{{ $action }}">
            <button type="submit" class="lc-bouton lc-bouton--primaire">Me désinscrire</button>
        </form>
        <p class="lc-aide">Vous préférez une pause, ou moins de lettres ? Dans chaque lettre, le lien “Faire une pause” suspend les envois, et “Personnaliser ma lettre” change le rythme.</p>
    </div>
@endsection
