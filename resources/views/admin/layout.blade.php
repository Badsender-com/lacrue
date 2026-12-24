<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <title>@yield('title') · Administration {{ config('lacrue.instance_name') }}</title>
    {{-- Couleurs et polices du design system (T45b) ; l'administration reste en thème clair. --}}
    <style>
        @font-face { font-family: "Space Grotesk"; src: url("/fonts/space-grotesk-500.woff2") format("woff2"); font-weight: 500; font-display: swap; }
        @font-face { font-family: "Space Grotesk"; src: url("/fonts/space-grotesk-700.woff2") format("woff2"); font-weight: 700; font-display: swap; }
        @font-face { font-family: "Schibsted Grotesk"; src: url("/fonts/schibsted-grotesk-400.woff2") format("woff2"); font-weight: 400; font-display: swap; }
        @font-face { font-family: "Schibsted Grotesk"; src: url("/fonts/schibsted-grotesk-700.woff2") format("woff2"); font-weight: 700; font-display: swap; }
        :root {
            color-scheme: light;
            --ink: #241B3B; --paper: #FFFFFF; --sheet: #F7EFEA; --rule: #D9D3DF; --muted: #5E5670;
            --blue: #241B3B; --stamp: #A8461F; --warn: #8A5A00; --ok: #2E6B34;
            --bandeau: #241B3B; --sur-bandeau: #F7EFEA; --choisi: #CFE0D6; --trait: #7FA898;
            --titre: 'Space Grotesk', 'Helvetica Neue', Arial, sans-serif;
            --texte: 'Schibsted Grotesk', 'Helvetica Neue', Arial, sans-serif;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--paper); color: var(--ink); font: 16px/1.55 var(--texte); }
        .admin-bar { background: var(--bandeau); color: var(--sur-bandeau); }
        header, main { max-width: 90rem; margin: 0 auto; padding: 1rem; }
        header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1.5rem; }
        header p { margin: 0; font: 700 1.1rem/1 var(--titre); }
        header a, header nav { color: var(--sur-bandeau); }
        header nav a { font-family: var(--titre); font-weight: 500; }
        header nav a[aria-current="page"] { font-weight: 700; color: var(--sur-bandeau); }
        header nav a[aria-current="page"]::before { content: ""; display: inline-block; width: 8px; height: 8px; margin-right: 4px; background: #E0703F; clip-path: polygon(0 0, 100% 50%, 0 100%); }
        header a:focus-visible, header button:focus-visible { outline-color: var(--sur-bandeau); }
        header button.secondary { color: var(--sur-bandeau); border-color: var(--sur-bandeau); }
        h1 { font: 700 2rem/1.15 var(--titre); letter-spacing: -0.01em; margin: 1rem 0 .5rem; }
        h2, h3 { font-family: var(--titre); font-weight: 700; }
        a { color: var(--blue); text-underline-offset: 3px; }
        a:focus-visible, button:focus-visible { outline: 2px solid var(--ink); outline-offset: 3px; }
        .muted { color: var(--muted); }
        nav a[aria-current="page"] { font-weight: 700; color: var(--ink); }
        .status { background: var(--choisi); border-left: 4px solid var(--trait); padding: .75rem 1rem; margin: 1rem 0; }
        .errors { background: var(--paper); border: 2px solid var(--stamp); padding: .75rem 1rem; margin: 1rem 0; }
        button, .button { font: 600 1rem/1 var(--titre); min-height: 44px; padding: .6rem 1rem; border: 2px solid var(--ink); background: var(--ink); color: var(--sheet); cursor: pointer; border-radius: 0; }
        button.secondary { background: transparent; color: var(--ink); }
        select, input { font: inherit; min-height: 44px; padding: .3rem .5rem; border: 2px solid var(--muted); border-radius: 0; background: #fff; color: var(--ink); }
        .account { display: flex; align-items: center; gap: .75rem; }
        .account button { min-height: 44px; }
        .auth-box { max-width: 26rem; background: var(--sheet); border: 1px solid var(--rule); padding: 1.25rem 1.5rem; margin: 1.5rem 0; }
        .auth-box .field { display: flex; flex-direction: column; gap: .3rem; margin-bottom: 1rem; }
        .auth-box input { width: 100%; }
        .error-text { color: var(--stamp); font-weight: 700; margin: 0; }
        .mono { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .85rem; }
    </style>
    @stack('styles')
</head>
<body>
    <div class="admin-bar">
    <header>
        <p>{{ config('lacrue.instance_name') }} · administration</p>
        @auth
        @if (auth()->user()->two_factor_confirmed_at)
        <nav aria-label="Administration">
            <a href="{{ route('admin.feeds') }}" @if (request()->routeIs('admin.feeds')) aria-current="page" @endif>État des flux</a>
            · <a href="{{ route('admin.follow-up') }}" @if (request()->routeIs('admin.follow-up*')) aria-current="page" @endif>Suivi</a>
            · <a href="{{ route('admin.media') }}" @if (request()->routeIs('admin.media*')) aria-current="page" @endif>Médias</a>
            · <a href="{{ route('admin.organizations') }}" @if (request()->routeIs('admin.organizations*')) aria-current="page" @endif>Organisations</a>
            · <a href="{{ route('admin.mappings') }}" @if (request()->routeIs('admin.mappings*')) aria-current="page" @endif>Correspondances</a>
            · <a href="{{ route('admin.dictionary') }}" @if (request()->routeIs('admin.dictionary*')) aria-current="page" @endif>Dictionnaire</a>
            · <a href="{{ route('admin.signups') }}" @if (request()->routeIs('admin.signups')) aria-current="page" @endif>Inscriptions</a>
            · <a href="{{ route('admin.clicks') }}" @if (request()->routeIs('admin.clicks')) aria-current="page" @endif>Clics</a>
            · <a href="{{ route('admin.reports') }}" @if (request()->routeIs('admin.reports')) aria-current="page" @endif>Rapports</a>
            · <a href="{{ route('admin.feedback') }}" @if (request()->routeIs('admin.feedback*')) aria-current="page" @endif>Retours</a>
            · <a href="{{ route('admin.project-message') }}" @if (request()->routeIs('admin.project-message*')) aria-current="page" @endif>Le mot</a>
            · <a href="{{ route('admin.changes') }}" @if (request()->routeIs('admin.changes')) aria-current="page" @endif>Journal</a>
        </nav>
        @endif
        <form method="post" action="{{ route('logout') }}" class="account">
            @csrf
            <a href="{{ route('admin.security') }}" @if (request()->routeIs('admin.security')) aria-current="page" @endif>{{ auth()->user()->name }}</a>
            <button type="submit" class="secondary">Se déconnecter</button>
        </form>
        @endauth
    </header>
    </div>
    <main>
        @yield('content')
    </main>
</body>
</html>
