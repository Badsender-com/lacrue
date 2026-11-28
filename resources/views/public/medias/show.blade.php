@extends('public.layout')

@section('title', $media->name)
@section('description', $media->description ?: 'Fiche de '.$media->name.' : ce que couvre le média, comment le suivre, et le diagnostic de son flux RSS.')
@section('canonical', rtrim((string) config('app.url'), '/').'/medias/'.$media->slug)

@php($statusClass = fn (string $key): string => match ($key) { 'included' => 'statut-repris', 'included_with_issues' => 'statut-a-ameliorer', default => 'statut-bloque' })

@push('styles')
<style>
    .retour { margin: 0 0 var(--espace-3); }
    .retour a { display: inline-flex; align-items: center; min-height: var(--zone-clic); }
    .fiche-logo { display: block; max-width: 12rem; max-height: 6rem; width: auto; height: auto; }
    @media (min-width: 900px) {
        .fiche-cote { grid-column: 2; grid-row: 1; position: sticky; top: var(--espace-3); }
        .fiche-corps { grid-column: 1; grid-row: 1; }
    }
    .fiche-faits { margin: 0; }
    .fiche-faits dt { padding-top: 12px; border-top: 1px solid var(--filet); }
    .fiche-faits dt:first-child { border-top: 0; padding-top: 0; }
    .fiche-faits dd { margin: 4px 0 12px; overflow-wrap: anywhere; }
    .fiche-faits dd a { display: inline-flex; align-items: center; min-height: var(--zone-clic); }
    .feeds { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--espace-1); }
    .feeds li { display: flex; flex-wrap: wrap; align-items: center; gap: 0 12px; }
    .feeds .feed-kind { font-family: var(--font-titre); font-weight: 600; }
    .copy { min-height: var(--zone-clic); padding: 0 16px; font-size: 15px; }
    .copy.done { background: var(--fond-choisi); color: var(--encre); }
    .fiche-corps > section + section { margin-top: var(--espace-8); }
    .fiche-corps h2 { margin-top: 0; }
    .score-carte { box-shadow: inset 0 0 0 1px var(--bord-carte); padding: var(--espace-3); display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--espace-1) var(--espace-3); align-items: center; margin: var(--espace-3) 0; }
    .score { margin: 0; font-family: var(--font-titre); font-size: 56px; font-weight: 700; line-height: 1; font-variant-numeric: tabular-nums; grid-row: span 2; }
    .score small { font-size: 20px; color: var(--encre-douce); }
    .score-jauge { height: 8px; background: var(--fond-accent); }
    .score-jauge span { display: block; height: 100%; }
    .score-haut .score-jauge span { background: var(--trait); }
    .score-moyen .score-jauge span { background: var(--action); }
    .score-bas .score-jauge span { background: var(--erreur); }
    .score-texte { display: flex; flex-wrap: wrap; align-items: center; gap: var(--espace-1) 12px; }
    .score-label { margin: 0; font-family: var(--font-titre); font-weight: 700; font-size: 17px; }
    .score-carte .raison { grid-column: 1 / -1; margin: 0; }
    .statut { font-size: 12px; }
    .statut-repris { background: var(--fond-choisi); box-shadow: inset 0 0 0 1px var(--encre); }
    .statut-a-ameliorer { box-shadow: inset 0 0 0 2px var(--action); }
    .statut-bloque { box-shadow: inset 0 0 0 2px var(--erreur); color: var(--erreur); }
    .fiche-corps details { margin: 0 0 var(--espace-3); }
    .fiche-corps summary { cursor: pointer; display: inline-flex; align-items: center; gap: 8px; min-height: var(--zone-clic); font-family: var(--font-titre); font-weight: 600; color: var(--lien-action); text-decoration: underline; text-underline-offset: 3px; }
    .fiche-corps details[open] > summary .lc-icone { transform: rotate(180deg); }
    .grille { max-width: 26rem; }
    .grille td:last-child { text-align: right; font-variant-numeric: tabular-nums; padding-right: 0; }
    .criteria { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 12px; }
    .criterion { padding: 12px 16px; box-shadow: inset 4px 0 0 var(--bord-carte), inset 0 0 0 1px var(--bord-carte); padding-left: 20px; }
    .criterion.blocking { box-shadow: inset 4px 0 0 var(--erreur), inset 0 0 0 1px var(--bord-carte); }
    .criterion.improve { box-shadow: inset 4px 0 0 var(--action), inset 0 0 0 1px var(--bord-carte); }
    .criterion p { margin: 6px 0 0; }
    .criterion .criterion-label { margin: 0; font-family: var(--font-titre); font-weight: 700; }
    .criterion .advice { font-size: 15px; }
    .level { display: flex; align-items: center; gap: 8px; }
    .level.blocking { color: var(--erreur); }
    .feed-block { margin-top: var(--espace-5); }
    .feed-block > h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; }
    .feed-url { font-family: var(--font-texte); font-weight: 400; font-size: 15px; color: var(--encre-douce); overflow-wrap: anywhere; }
    .feed-status { display: flex; flex-wrap: wrap; align-items: center; gap: var(--espace-1) 12px; }
    .table-wrap { overflow-x: auto; }
    .reseaux { list-style: none; margin: 0; padding: 0; }
    .reseaux li { overflow-wrap: anywhere; }
    .reseaux li + li { margin-top: 4px; }
    .report-table th:not(:first-child), .report-table td { text-align: right; font-variant-numeric: tabular-nums; }
    .report-table th, .report-table td { padding-left: 12px; }
    .report-table th:first-child { padding-left: 0; }
    .report-table thead th { vertical-align: bottom; }
    .report-table caption { text-align: left; caption-side: top; padding-bottom: 8px; font-size: 15px; color: var(--encre-douce); }
    .report-partial td, .report-note { color: var(--encre-douce); }
    .report-note { font-weight: 400; }
    .mappings td:last-child, .mappings th:last-child { text-align: right; font-variant-numeric: tabular-nums; padding-right: 0; }
    .mapping-rejected td:nth-child(2), .mapping-proposed td:nth-child(2) { color: var(--encre-douce); }
    .visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    @media (max-width: 599px) {
        .report-table { font-size: 14px; }
        .report-table thead th { font-size: 11px; letter-spacing: 0.04em; }
        .report-table th, .report-table td { padding-left: 8px; padding-right: 0; }
        .score { font-size: 44px; }
    }
    [hidden] { display: none !important; }
    .lc-encart a { color: var(--encre); }
</style>
@endpush

@section('content')
    <p class="retour"><a class="lc-lien" href="{{ route('media.index') }}">← Tous les médias</a></p>

    <div class="lc-tete-page">
        @if ($logoPath)<img src="{{ $logoPath }}" alt="" class="fiche-logo" loading="lazy">@endif
        <h1 id="presentation">{{ $media->name }}</h1>
        @if ($media->description)<p class="chapo">{{ $media->description }}</p>@endif
    </div>

    <div class="lc-deux-colonnes lc-section">
        {{-- 1. Présentation du média : la fiche, puis le sommaire (en tête sur mobile, à droite sur ordinateur). --}}
        <div class="fiche-cote lc-pile lc-pile--large">
            <dl class="fiche-faits">
                <dt class="lc-libelle">Site</dt><dd><a class="lc-lien" href="{{ $media->website_url }}">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($media->website_url, '/')) }}</a></dd>
                @if ($media->country)<dt class="lc-libelle">Pays</dt><dd>{{ config('lacrue.country_labels')[$media->country] ?? $media->country }}{{ $region ? ' · '.$region : '' }}</dd>@endif
                @if ($themes)<dt class="lc-libelle">{{ count($themes) > 1 ? 'Thèmes' : 'Thème' }}</dt><dd>{{ implode(', ', $themes) }}</dd>@endif
                @if ($media->paywall_status)<dt class="lc-libelle">Accès</dt><dd>{{ $media->paywall_status->sentence() }}</dd>@endif
                <dt class="lc-libelle">Infolettre</dt>
                <dd>
                    @if ($media->newsletter_url)<a class="lc-lien" href="{{ $media->newsletter_url }}">S’abonner à son infolettre</a>
                    @elseif ($media->has_newsletter)Oui, sur <a class="lc-lien" href="{{ $media->website_url }}">son site</a>
                    @else Pas d’infolettre connue @endif
                </dd>
                <dt class="lc-libelle">Flux RSS</dt>
                <dd>
                    @if ($feeds)
                        <ul class="feeds">
                            @foreach ($feeds as $f)
                                <li>
                                    <span class="feed-kind">{{ $f['label'] }}</span>
                                    <a class="lc-lien" href="{{ $f['url'] }}">{{ $f['url'] }}</a>
                                    <button type="button" class="lc-bouton lc-bouton--secondaire copy" data-copy="{{ $f['url'] }}" hidden>Copier<span class="visually-hidden"> l’adresse du flux : {{ mb_strtolower($f['label']) }}</span></button>
                                </li>
                            @endforeach
                        </ul>
                        <p class="copy-status visually-hidden" role="status" data-copy-status></p>
                    @else Pas de flux connu @endif
                </dd>
                @if ($media->donation_url || $media->subscription_url)
                    <dt class="lc-libelle">Soutenir</dt>
                    <dd><ul class="reseaux">@if ($media->donation_url)<li><a class="lc-lien" href="{{ $media->donation_url }}" rel="noopener">Faire un don</a></li>@endif @if ($media->subscription_url)<li><a class="lc-lien" href="{{ $media->subscription_url }}" rel="noopener">S’abonner (numérique ou papier)</a></li>@endif</ul></dd>
                @endif
                @php($socials = \App\Domain\Media\SocialLinks::forDisplay($media->mastodon_url, $media->social_links))
                <dt class="lc-libelle">Réseaux sociaux</dt>
                <dd>@if ($socials === [])Pas de compte connu @else<ul class="reseaux">@foreach ($socials as $social)<li>{{ $social['label'] }} : <a class="lc-lien" href="{{ $social['url'] }}" rel="noopener">{{ $social['label'] === 'Mastodon' ? $social['text'] : preg_replace('#^https://(www\.)?#', '', rtrim($social['url'], '/')) }}</a></li>@endforeach</ul>@endif</dd>
                <dt class="lc-libelle">Ces 30 derniers jours</dt><dd>{{ $recentCount }} {{ $recentCount > 1 ? 'articles reçus' : 'article reçu' }}</dd>
            </dl>

            <nav aria-labelledby="sommaire-titre">
                <p class="lc-libelle" id="sommaire-titre">Sur cette page</p>
                <ol class="lc-sommaire">
                    @if ($monthlyReport)<li><a class="lc-lien" href="#rapport">Ce que la lettre apporte à ce média</a></li>@endif
                    <li><a class="lc-lien" href="#diagnostic">Diagnostic du flux RSS</a></li>
                    <li><a class="lc-lien" href="#categories">Rangement par catégorie</a></li>
                    <li><a class="lc-lien" href="#vous">Vous faites partie de ce média ?</a></li>
                </ol>
            </nav>
        </div>

        <div class="fiche-corps">
    @if ($monthlyReport)
        @include('public.medias._report')
    @endif

    {{-- 2. Diagnostic du flux --}}
    <section class="part" aria-labelledby="diagnostic">
        <h2 id="diagnostic">Diagnostic du flux RSS</h2>
        <p>Ce diagnostic se fait automatiquement, à partir de la lecture régulière du flux. Il dit ce qui marche, ce qui nous empêche de reprendre le média, et ce qui rendrait ses articles plus faciles à lire et à ranger. Il ne joue pas sur la sélection.</p>

        <div class="score-carte score-{{ $score >= 65 ? 'haut' : ($score >= 40 ? 'moyen' : 'bas') }}">
            <p class="score">{{ $score }}<small>/100</small></p>
            <div class="score-jauge" aria-hidden="true"><span style="width: {{ max(0, min(100, $score)) }}%"></span></div>
            <div class="score-texte">
                <p class="score-label">Qualité pour la reprise : {{ mb_strtolower($scoreLabel) }}</p>
                @if ($media->follow_status === App\Enums\FollowStatus::Excluded)
                    <span class="lc-etiquette statut statut-bloque">Écarté</span>
                @else
                    <span class="lc-etiquette statut {{ $statusClass($diagnostic->status->value) }}">{{ $status }}</span>
                @endif
            </div>
            @if ($media->follow_status === App\Enums\FollowStatus::Excluded)<p class="raison">{{ $media->excluded_reason }}</p>@endif
        </div>

        <details>
            <summary>Comment ce score est calculé @include('public.partials.icon', ['name' => 'chevron', 'small' => true])</summary>
            <p>Chaque critère pèse un nombre de points, 100 en tout. Un critère bon rapporte tous ses points, un critère à améliorer {{ $improveShare }} %, un critère bloquant aucun. Un critère pas encore observé ne compte pas, ni les rubriques que nous n’avons pas encore relues (ce retard est de notre côté). Un seul critère bloquant limite le score à {{ $blockingCap }}. L’image et l’infolettre relèvent du choix du média : elles sont expliquées, pas notées.</p>
            <table class="lc-table grille">
                <tbody>
                    @foreach ($grid as $row)<tr><td>{{ $row['label'] }}</td><td>{{ $row['points'] }} points</td></tr>@endforeach
                </tbody>
            </table>
        </details>

        @if ($feedBlocks === [])
            @include('public.medias._criteria', ['criteria' => $criteria, 'h' => 3])
        @else
            @if (count($feedBlocks) > 1)
                <p>Ce média a {{ count($feedBlocks) }} flux. Son statut et son score sont ceux de son meilleur flux{{ collect($feedBlocks)->contains('active', true) ? ' actif' : '' }} ; chacun est détaillé ci-dessous.</p>
            @endif

            @php($anyActive = collect($feedBlocks)->contains('active', true))
            @foreach ($feedBlocks as $block)
                <section class="feed-block" aria-labelledby="flux-{{ $block['id'] }}">
                    <h3 id="flux-{{ $block['id'] }}">{{ $block['label'] }} <span class="feed-url">{{ preg_replace('#^https?://(www\.)?#', '', $block['url']) }}</span></h3>
                    @if (! $block['active'] && $anyActive)
                        <p>Ce flux est désactivé : nous ne le lisons plus. Il n’entre pas dans le score.</p>
                    @else
                        @if (! $block['active'])<p>Ce flux est désactivé : nous ne le lisons plus.</p>@endif
                        @if (count($feedBlocks) > 1)
                            <p class="feed-status"><span class="lc-etiquette statut {{ $statusClass($block['statusKey']) }}">{{ $block['status'] }}</span> {{ $block['score'] }}/100{{ $block['isBest'] ? ' · c’est ce flux qui donne le score du média' : '' }}</p>
                        @endif
                        @include('public.medias._criteria', ['criteria' => $block['criteria'], 'h' => 4])
                    @endif
                </section>
            @endforeach
        @endif
    </section>

    {{-- 3. Rangement par catégorie --}}
    <section class="part" aria-labelledby="categories">
        <h2 id="categories">Rangement par catégorie</h2>
        <p>Quand un article porte une rubrique ou une étiquette dans le flux, ou une rubrique dans son adresse (écrite ici entre barres, comme «&nbsp;/monde/&nbsp;»), nous pouvons la faire correspondre à un de nos thèmes. Ces correspondances sont préparées avec un assistant d’IA, puis validées par l’équipe.</p>
        <ul class="lc-liste lc-liste--puces">
            <li><span>Une catégorie validée range l’article dans ce thème.</span></li>
            <li><span>Une catégorie ignorée ne compte pas : trop large, ou sans rapport avec nos thèmes.</span></li>
            <li><span>Une catégorie en attente n’a pas encore été examinée et ne compte pas non plus.</span></li>
        </ul>
        <p>Les mots du titre et de l’extrait comptent aussi, même quand une catégorie est validée ; un article garde {{ \App\Domain\Classification\Classifier::MAX_THEMES }} thèmes au plus : <a class="lc-lien" href="{{ route('rule.words') }}">voir les mots du classement</a>.</p>
        @php($decided = array_values(array_filter($mappings, fn ($m) => $m['state'] !== 'proposed')))
        @php($pending = array_values(array_filter($mappings, fn ($m) => $m['state'] === 'proposed')))
        @if ($mappings === [])
            <p>Nous n’avons relevé aucune catégorie dans les articles de ce média : ils sont rangés d’après leurs mots.</p>
        @else
            @if ($decided === [])
                <p>Aucune de ses catégories n’a encore été examinée : ses articles sont rangés d’après leurs mots.</p>
            @else
                <div class="table-wrap">
                    <table class="lc-table mappings">
                        <caption class="visually-hidden">Catégories examinées du flux de {{ $media->name }} et leur rangement</caption>
                        <thead><tr><th scope="col">Catégorie dans le flux</th><th scope="col">Rangée dans</th><th scope="col">Articles</th></tr></thead>
                        <tbody>
                            @foreach ($decided as $m)
                                <tr class="mapping-{{ $m['state'] }}"><td>{{ $m['value'] }}</td><td>{{ $m['theme'] ?? 'Ignorée' }}</td><td>{{ $m['articles'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($pending !== [])
                <details class="pending">
                    <summary>{{ count($pending) }} {{ count($pending) > 1 ? 'catégories en attente d’examen' : 'catégorie en attente d’examen' }} @include('public.partials.icon', ['name' => 'chevron', 'small' => true])</summary>
                    <div class="table-wrap">
                        <table class="lc-table mappings">
                            <caption class="visually-hidden">Catégories pas encore examinées, les plus fréquentes d’abord</caption>
                            <thead><tr><th scope="col">Catégorie dans le flux</th><th scope="col">Articles</th></tr></thead>
                            <tbody>
                                @foreach (array_slice($pending, 0, 30) as $m)
                                    <tr class="mapping-proposed"><td>{{ $m['value'] }}</td><td>{{ $m['articles'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($pending) > 30)<p class="lc-aide">Et {{ count($pending) - 30 }} autres, moins fréquentes.</p>@endif
                </details>
            @endif
        @endif
        <p>
            Une correspondance vous semble fausse, ou une de vos rubriques mériterait un autre thème ?
            <a class="lc-lien" href="mailto:{{ $contact }}?subject={{ rawurlencode('Catégories de '.$media->name) }}">Écrivez-nous</a>.
        </p>
    </section>

    <section class="lc-encart" aria-labelledby="vous">
        <h2 id="vous">@include('public.partials.icon', ['name' => 'media'])Vous faites partie de ce média ?</h2>
        <p>
            Nous ne gardons pas vos lecteurs : nous vous les envoyons.
            {{ config('lacrue.instance_name') }} est une infolettre qui renvoie ses lectrices et lecteurs vers les médias indépendants : un titre, un court extrait,
            un lien vers votre site et vers votre infolettre. Nous ne reprenons jamais vos articles en entier. Nous comptons seulement les clics vers votre site, en totaux par jour, sans rien savoir des personnes qui cliquent.
        </p>
        <p>
            Une question, une correction, une présentation à nous proposer, un nouveau flux, ou vous préférez ne pas figurer dans la lettre :
            <a class="lc-lien" href="mailto:{{ $contact }}?subject={{ rawurlencode('Fiche '.$media->name) }}">{{ $contact }}</a>.
        </p>
    </section>
        </div>
    </div>

    {{-- Boutons « Copier » : visibles seulement si le navigateur sait copier ; sans JavaScript, les liens suffisent. --}}
    <script nonce="{{ $cspNonce ?? '' }}">
    (function () {
        if (!navigator.clipboard || !window.isSecureContext) { return; }
        var status = document.querySelector('[data-copy-status]');
        Array.prototype.forEach.call(document.querySelectorAll('button[data-copy]'), function (button) {
            button.hidden = false;
            var label = button.firstChild.nodeValue;
            button.addEventListener('click', function () {
                navigator.clipboard.writeText(button.getAttribute('data-copy')).then(function () {
                    button.firstChild.nodeValue = 'Copié';
                    button.classList.add('done');
                    if (status) { status.textContent = 'Copié dans le presse-papiers.'; }
                    setTimeout(function () { button.firstChild.nodeValue = label; button.classList.remove('done'); }, 2000);
                });
            });
        });
    })();
    </script>

@endsection
