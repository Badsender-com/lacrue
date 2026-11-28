@extends('public.layout')

@php($title ??= 'Ce lien n’est plus valable')

@section('title', $title)

@section('content')
    <div class="lc-tete-page">
        <h1>{{ $title }}</h1>
        <p class="chapo">{{ $message ?? 'Il a peut-être expiré : une inscription non confirmée est effacée au bout de '.(int) config('lacrue.signup.pending_days').' jours. Il a peut-être aussi été mal copié.' }}</p>
    </div>
    @include('public.partials.exits')
@endsection
