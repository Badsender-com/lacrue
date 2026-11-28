@extends('public.layout')

@section('title', 'Je n’ai rien demandé')

@include('public.partials.page-parts')

@section('content')
    <div class="lc-tete-page">
        <h1>Je n’ai rien demandé</h1>
        <p class="chapo">Un clic sur ce bouton efface votre adresse et vos choix. Il sert si vous n’êtes pas à l’origine de cette inscription, ou si vous ne voulez plus de la lettre.</p>
    </div>
    <div class="lc-action">
        <form method="post" action="{{ $action }}">
            <button type="submit" class="lc-bouton lc-bouton--primaire">Me désinscrire et effacer mon adresse</button>
        </form>
        <p class="lc-aide">Nous ne gardons rien : ni l’adresse, ni les réglages. Vous ne recevrez plus rien de notre part.</p>
    </div>
@endsection
