@extends('public.layout')

@section('title', 'Page introuvable')

@section('content')
    <div class="lc-tete-page">
        <h1>Page introuvable</h1>
        <p class="chapo">Cette adresse ne mène à aucune page. Elle a peut-être été mal copiée, ou la page a changé de place.</p>
    </div>
    @include('public.partials.exits')
@endsection
