@extends('public.layout')

@section('title', 'Merci pour votre avis')

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <div class="lc-tete-page">
        <h1>Merci pour votre avis</h1>
        <p class="chapo">Votre avis est enregistré. Nous lisons chaque réponse pour ajuster la sélection et le classement des articles.</p>
        <p>Une autre remarque plus tard ? Le lien “Votre avis sur la lettre”, en bas de chaque lettre, ramène à ce formulaire.</p>
        <p><a class="lc-lien" href="{{ route('feedback.show') }}">Envoyer un autre avis</a><span class="lc-sep"> · </span><a class="lc-lien" href="{{ route('rule') }}">Comment nous choisissons les articles</a></p>
    </div>
@endsection
