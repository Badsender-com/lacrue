@extends('public.layout')

@section('title', 'Trop d’essais')

@section('content')
    <div class="lc-tete-page">
        <h1>Trop d’essais</h1>
        <p class="chapo">Ce formulaire a été envoyé trop souvent depuis votre connexion. Attendez quelques minutes, puis réessayez.</p>
    </div>
    <div class="lc-texte lc-section">
        <p class="texte-petit">Cette limite protège les personnes dont l’adresse pourrait être inscrite sans leur accord. Si vous partagez une connexion avec beaucoup d’autres personnes (bureau, école) et que le blocage dure, écrivez-nous : <a class="lc-lien" href="mailto:{{ config('lacrue.contact_email') }}">{{ config('lacrue.contact_email') }}</a>.</p>
        <p><a class="lc-lien lc-lien--action" href="{{ route('home') }}">Revenir au formulaire</a></p>
    </div>
@endsection
