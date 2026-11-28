@extends('public.layout')

@section('title', 'Une erreur est survenue')

@section('content')
    <div class="lc-tete-page">
        <h1>Une erreur est survenue</h1>
        <p class="chapo">Le problème vient de chez nous, pas de vous. Réessayez dans quelques minutes. S’il persiste, écrivez-nous à <a class="lc-lien" href="mailto:{{ config('lacrue.contact_email') }}">{{ config('lacrue.contact_email') }}</a>.</p>
    </div>
    @include('public.partials.exits')
@endsection
