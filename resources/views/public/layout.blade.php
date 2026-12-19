<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('lacrue.instance_name') }}</title>
    <meta name="description" content="@yield('description', 'Une infolettre gratuite qui rassemble les articles de médias indépendants, selon vos thèmes et votre rythme.')">
    <meta name="color-scheme" content="light dark">
    @hasSection('canonical')
    {{-- Référencement (T44) : adresse canonique et aperçu de partage, sans image ni script tiers. --}}
    <link rel="canonical" href="@yield('canonical')">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:site_name" content="{{ config('lacrue.instance_name') }}">
    <meta property="og:url" content="@yield('canonical')">
    <meta property="og:title" content="@yield('title')">
    <meta property="og:description" content="@yield('description', 'Une infolettre gratuite qui rassemble les articles de médias indépendants, selon vos thèmes et votre rythme.')">
    <meta name="twitter:card" content="summary">
    @endif
    @stack('head')
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    {{-- Feuille de style et polices servies par l'instance : aucune ressource extérieure (ADR 009). --}}
    <link rel="preload" href="/fonts/space-grotesk-700.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/schibsted-grotesk-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/css/lacrue.css?v={{ @filemtime(public_path('css/lacrue.css')) ?: 1 }}">
    @stack('styles')
</head>
<body>
    <a class="lc-evitement" href="#contenu">Aller au contenu</a>
    @include('public.partials.beta-notice')
    <header class="lc-entete">
        <div class="lc-conteneur">
            @include('public.partials.logo')
            <nav class="lc-nav" aria-label="Navigation principale">
                <a href="{{ route('media.index') }}" @if (request()->routeIs('media.*')) aria-current="page" @endif>Les médias</a>
                <a href="{{ route('rule') }}" @if (request()->routeIs('rule*')) aria-current="page" @endif>La règle</a>
            </nav>
            @unless (View::hasSection('sans-inscription'))
            <a class="lc-bouton lc-bouton--sur-bandeau" href="{{ route('home') }}">Recevoir {{ config('lacrue.instance_name') }}</a>
            @endunless
        </div>
    </header>
    <main id="contenu">
        <div class="lc-conteneur">
            @yield('content')
        </div>
    </main>
    <footer class="lc-pied">
        <div class="lc-conteneur">
            <div class="lc-ligne" style="gap:24px">
                @include('public.partials.logo', ['size' => 20])
                <p><a class="lc-lien" href="{{ route('media.index') }}">Les médias</a><span class="lc-sep"> · </span><a class="lc-lien" href="{{ route('rule') }}">La règle</a><span class="lc-sep"> · </span><a class="lc-lien" href="{{ route('privacy') }}">Mentions légales et vie privée</a><span class="lc-sep"> · </span>Contact : <a class="lc-lien" href="mailto:{{ config('lacrue.contact_email') }}">{{ config('lacrue.contact_email') }}</a></p>
            </div>
            @php($instanceLinks = \App\Domain\Instance\InstanceLinks::fromConfig())
            @if ($instanceLinks->social() !== [])
                <p>Suivre {{ config('lacrue.instance_name') }} : @foreach ($instanceLinks->social() as $account)@if (! $loop->first)<span class="lc-sep"> · </span>@endif<a class="lc-lien" href="{{ $account['url'] }}" rel="{{ $account['name'] === 'Mastodon' ? 'me noopener' : 'noopener' }}">{{ $account['name'] }}</a>@endforeach</p>
            @endif
            <p class="lc-pied-note">Ces pages ne déposent aucun cookie et ne mesurent pas leur audience. {{ config('lacrue.instance_name') }} est un logiciel libre, porté par {{ config('lacrue.publisher') }}.@if ($source = $instanceLinks->source()) Son code source est public, <a class="lc-lien" href="{{ $source['url'] }}" rel="noopener">{{ $source['label'] }}</a>.@endif</p>
        </div>
    </footer>
</body>
</html>
