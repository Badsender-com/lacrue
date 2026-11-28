@extends('public.layout')

@section('title', 'Page expirée')

@section('content')
    <div class="lc-tete-page">
        <h1>Page expirée</h1>
        <p class="chapo">La page est restée ouverte trop longtemps. Rechargez-la, puis recommencez.</p>
    </div>
    @include('public.partials.exits')
@endsection
