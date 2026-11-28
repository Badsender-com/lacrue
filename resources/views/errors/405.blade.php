@extends('public.layout')

@section('title', 'Action impossible')

@section('content')
    <div class="lc-tete-page">
        <h1>Action impossible</h1>
        <p class="chapo">Cette page ne s’ouvre pas ainsi. Si vous avez suivi un lien d’une lettre, utilisez le bouton de la page qu’il ouvre.</p>
    </div>
    @include('public.partials.exits')
@endsection
