@extends('public.layout')

@section('title', $justConfirmed ? 'Inscription confirmée' : 'Inscription déjà confirmée')
@section('sans-inscription', '1')

@section('content')
    <div class="lc-tete-page">
        @include('public.partials.steps', ['current' => 3])
        @if ($justConfirmed)
            <h1>Inscription confirmée</h1>
            <p class="chapo">Merci. Vos lettres arrivent désormais selon vos réglages.</p>
        @else
            <h1>Inscription déjà confirmée</h1>
            <p class="chapo">Votre inscription était déjà confirmée : rien ne change.</p>
        @endif
    </div>
    @include('public.partials.next-steps')
@endsection
