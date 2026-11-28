@extends('public.layout')

@section('title', 'Maintenance en cours')

@section('content')
    <div class="lc-tete-page">
        <h1>Maintenance en cours</h1>
        <p class="chapo">Le site revient dans quelques minutes.</p>
    </div>
    @include('public.partials.exits')
@endsection
