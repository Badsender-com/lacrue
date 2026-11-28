@extends('public.layout')

@section('title', $title)

@push('head')
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <div class="lc-tete-page">
        <h1>{{ $title }}</h1>
        <p class="chapo">{{ $message }}</p>
    </div>
    <p class="lc-section"><a class="lc-lien lc-lien--action" href="{{ route('home') }}">Revenir à l’accueil</a></p>
@endsection
