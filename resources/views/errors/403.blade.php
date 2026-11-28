@extends('public.layout')

@section('title', 'Accès refusé')

@section('content')
    <div class="lc-tete-page">
        <h1>Accès refusé</h1>
        <p class="chapo">Vous n’avez pas accès à cette page.</p>
    </div>
    @include('public.partials.exits')
@endsection
