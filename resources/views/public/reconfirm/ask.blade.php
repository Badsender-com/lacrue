@extends('public.layout')

@section('title', $paused ? 'Reprendre mes lettres' : 'Vous lisez toujours ?')

@push('head')
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@include('public.partials.page-parts')

@section('content')
    @if ($paused)
        <div class="lc-tete-page">
            <h1>Reprendre mes lettres</h1>
            <p class="chapo">Vos lettres sont en pause : vous n’aviez pas répondu à la question “Vous lisez toujours ?”. Un clic, et elles reprennent selon vos réglages.</p>
        </div>
        <div class="lc-action">
            <form method="post" action="{{ $action }}">
                <button type="submit" class="lc-bouton lc-bouton--primaire">Reprendre mes lettres</button>
            </form>
            @if ($eraseOn)
                <p class="lc-aide">Sans nouvelle de vous, nous effaçons votre adresse et vos réglages le {{ $eraseOn }}.</p>
            @endif
        </div>
    @else
        <div class="lc-tete-page">
            <h1>Vous lisez toujours ?</h1>
            <p class="chapo">Nous ne savons pas si nos lettres sont lues : nous ne mesurons pas leur ouverture. Alors nous vous le demandons tous les {{ (int) config('lacrue.reconfirm.banner_after_days') }} jours. Un clic suffit.</p>
        </div>
        <div class="lc-action">
            <form method="post" action="{{ $action }}">
                <button type="submit" class="lc-bouton lc-bouton--primaire">Oui, je lis toujours</button>
            </form>
            <p class="lc-aide">Vous préférez arrêter ? Le lien “Me désinscrire”, en bas de chaque lettre, efface votre adresse et vos réglages.</p>
        </div>
    @endif
@endsection
