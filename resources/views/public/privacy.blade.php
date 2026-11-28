@extends('public.layout')

@section('title', 'Mentions légales et vie privée')
@section('description', 'Qui publie La Crue, quelles données nous gardons, pourquoi, combien de temps, et comment exercer vos droits.')
@section('canonical', rtrim((string) config('app.url'), '/').'/confidentialite')

@php
    // Le corps vient de docs/vie-privee.md (PrivacyController) ; seul son rendu est adapté ici :
    // chapo, ancres et sommaire des intertitres, tableaux du design system.
    $html = (string) preg_replace('#</h1>\s*<p>#', "</h1>\n<p class=\"chapo\">", $content, 1);
    $sections = [];
    $html = (string) preg_replace_callback('#<h2>(.*?)</h2>#s', static function (array $m) use (&$sections): string {
        $id = \Illuminate\Support\Str::slug(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));
        $sections[$id] = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5);

        return '<h2 id="'.e($id).'">'.$m[1].'</h2>';
    }, $html);
    $html = str_replace(['<table>', '</table>'], ['<div class="table-wrap"><table class="lc-table">', '</table></div>'], $html);
@endphp

@push('styles')
<style>
    .privacy h1 { margin-bottom: var(--espace-2); }
    .privacy .chapo { margin-bottom: var(--espace-2); }
    .privacy h2 { scroll-margin-top: var(--espace-2); }
    .privacy h3 { margin-top: var(--espace-5); }
    .privacy p, .privacy ul, .privacy ol { margin: 0 0 var(--espace-2); }
    .privacy a { color: var(--encre); font-weight: 500; text-decoration: underline; text-underline-offset: 3px; }
    .privacy .table-wrap { overflow-x: auto; margin: var(--espace-2) 0 var(--espace-3); }
    .privacy .lc-table td:first-child { font-family: var(--font-titre); font-weight: 600; width: 11rem; }
    .privacy code { overflow-wrap: anywhere; }
    @media (min-width: 900px) {
        .privacy-cote { grid-column: 2; grid-row: 1; position: sticky; top: var(--espace-3); }
        .privacy { grid-column: 1; grid-row: 1; }
    }
</style>
@endpush

@section('content')
<div class="lc-deux-colonnes">
    @if ($sections !== [])
    <aside class="privacy-cote" aria-label="Sommaire">
        <nav aria-labelledby="sommaire-titre">
            <p class="lc-libelle" id="sommaire-titre">Sur cette page</p>
            <ol class="lc-sommaire">
                @foreach ($sections as $id => $title)
                    <li><a class="lc-lien" href="#{{ $id }}">{{ $title }}</a></li>
                @endforeach
            </ol>
        </nav>
    </aside>
    @endif
    <article class="privacy lc-texte">
        {!! $html !!}
    </article>
</div>
@endsection
