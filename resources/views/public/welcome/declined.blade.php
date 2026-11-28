@extends('public.layout')

@section('title', 'Votre adresse est effacée')

@section('content')
    <div class="lc-tete-page">
        <h1>Votre adresse est effacée</h1>
        <p class="chapo">Vous ne recevrez plus rien de notre part. Nous n’avons gardé ni l’adresse, ni les réglages.</p>
    </div>
    <div class="lc-texte lc-section">
        <p class="texte-petit">Si quelqu’un a inscrit votre adresse sans votre accord, ce clic nous aide aussi à repérer les abus du formulaire. Nous comptons ces désinscriptions chaque jour, sans rien garder sur vous.</p>
        <p><a class="lc-lien lc-lien--action" href="{{ route('home') }}">Revenir à l’accueil</a></p>
    </div>
@endsection
