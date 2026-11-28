@extends('public.layout')

@section('title', $resumed ? 'Vos lettres reprennent' : 'C’est noté, merci')

@push('head')
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <div class="lc-tete-page">
        @if ($resumed)
            <h1>Vos lettres reprennent</h1>
            <p class="chapo">Merci. Vous recevrez la prochaine lettre à l’heure prévue par vos réglages.</p>
        @else
            <h1>C’est noté, merci</h1>
            <p class="chapo">Vos lettres continuent comme avant. Nous vous reposerons la question dans {{ (int) config('lacrue.reconfirm.banner_after_days') }} jours.</p>
        @endif
    </div>
    @include('public.partials.next-steps')
@endsection
