@extends('public.layout')

@section('title', $seo['title'])
@section('description', $seo['description'])
@section('canonical', $seo['canonical'])

@push('head')
    {{-- Données structurées (T44) : liste des médias repris et questions fréquentes, telles qu'affichées. --}}
    <script type="application/ld+json" nonce="{{ $cspNonce ?? '' }}">@json($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)</script>
@endpush

@push('styles')
<style>
    .filtres { margin-top: var(--espace-5); }
    .filtres summary { list-style: none; align-self: flex-start; }
    .filtres summary::-webkit-details-marker { display: none; }
    .filtres details[open] > summary { margin-bottom: var(--espace-1); }
    .filtres fieldset { margin-top: var(--espace-3); }
    .filtres .lc-choix { display: flex; flex-wrap: wrap; gap: var(--espace-1); }
    .filtres .lc-carte { min-height: var(--zone-clic); padding: 8px 14px; font-size: 15px; }
    .filtres .lc-select { min-width: 16rem; }
    .filtres .lc-select .lc-champ { height: var(--zone-clic); font-size: 15px; }
    .filtres .lc-select .lc-icone { top: 12px; }
    .filtres .lc-option { margin-top: var(--espace-3); }
    .filtres .actions { margin-top: var(--espace-3); }
    .resultat { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--espace-1) var(--espace-2); margin: var(--espace-3) 0; }
    .resultat a { display: inline-flex; align-items: center; min-height: var(--zone-clic); }
    .lettre { margin-top: var(--espace-5); }
    .media-list { list-style: none; margin: 0; padding: 0; }
    .media-list .lc-media h3 { margin: 0 0 8px; }
    .media-list .lc-media > div { flex: 1 1 0; min-width: 0; }
    .lc-media ul.lc-ligne { list-style: none; margin: 0; padding: 0; }
    .lc-media a.lc-etiquette { display: inline-flex; align-items: center; min-height: 24px; text-decoration: none; }
    .lc-media a.lc-etiquette:hover { box-shadow: inset 0 0 0 2px var(--encre); }
    .lc-media a.lc-etiquette--local:hover { box-shadow: inset 0 0 0 2px var(--lien-action); }
    .lc-etiquette--attente { background: var(--fond-inactif); box-shadow: inset 0 0 0 1px var(--bord-carte); color: var(--encre-douce); }
    .lc-etiquette--plus { box-shadow: inset 0 0 0 1px var(--bord-carte); }
    .pas-encore h3 a { color: var(--encre-douce); }
    .pas-encore .lc-aide { margin-top: 8px; }
    ul.lc-media-liens { list-style: none; padding: 0; display: flex; flex-wrap: wrap; justify-content: flex-end; column-gap: 12px; max-width: 50%; flex: 0 0 auto; }
    ul.lc-media-liens li { display: inline-flex; align-items: center; gap: 12px; }
    ul.lc-media-liens li + li::before { content: "·"; color: var(--encre-douce); }
    ul.lc-media-liens a { display: inline-flex; align-items: center; min-height: var(--zone-clic); }
    .questions { margin-top: var(--espace-10); }
    .questions h3 { margin-top: var(--espace-3); }
    .visuellement-masque { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    [hidden] { display: none !important; }
    @media (max-width: 599px) {
        ul.lc-media-liens { justify-content: flex-start; max-width: none; column-gap: 20px; }
        ul.lc-media-liens li + li::before { content: none; }
        .filtres .lc-select { min-width: 0; width: 100%; }
    }
</style>
@endpush

@section('content')
    <div class="lc-tete-page">
        <h1>Annuaire des médias indépendants</h1>
        <p class="chapo">Les {{ $counts['included'] }} médias indépendants que {{ config('lacrue.instance_name') }} lit chaque jour, en France, en Belgique, en Suisse, au Québec et au Maghreb. Chaque fiche dit ce que couvre le média et comment le suivre : son infolettre, son flux RSS, ses réseaux.</p>
        <p>{{ $counts['not_yet'] }} autres médias font partie du relevé : nous ne pouvons pas encore lire leurs articles. Ce qu’est un média indépendant, comment un média entre dans la liste : <a class="lc-lien" href="#questions">voir les questions fréquentes</a>. Comment nous choisissons les articles de chaque lettre : <a class="lc-lien" href="{{ route('rule') }}">lire la règle</a>.</p>
    </div>

    <form class="lc-recherche filtres" method="get" action="{{ route('media.index') }}" role="search" aria-label="Chercher et filtrer les médias" data-filters>
        <label class="lc-label" for="q">Chercher un média</label>
        <div class="lc-recherche-ligne">
            <input class="lc-champ" type="search" id="q" name="q" value="{{ $filters->query }}" maxlength="100" autocomplete="off">
            <button type="submit" class="lc-bouton lc-bouton--primaire" data-submit>@include('public.partials.icon', ['name' => 'chercher', 'small' => true])Chercher</button>
        </div>

        <details @if ($filters->activeCount() > 0 || $filters->notYet) open @endif>
            <summary class="lc-bouton lc-bouton--secondaire">@include('public.partials.icon', ['name' => 'filtres', 'small' => true])Filtres<span data-active-count>{{ $filters->activeCount() > 0 ? ' ('.$filters->activeCount().')' : '' }}</span></summary>

            <fieldset class="lc-groupe">
                <legend class="lc-label">Thèmes</legend>
                <div class="lc-choix">
                    @foreach ($themeOptions as $slug => $label)
                        <label class="lc-carte"><input class="lc-coche" type="checkbox" name="theme[]" value="{{ $slug }}" @checked(in_array($slug, $filters->themes, true))>{{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>

            @if (count($formatOptions) > 1)
            <fieldset class="lc-groupe">
                <legend class="lc-label">Formats</legend>
                <div class="lc-choix">
                    @foreach ($formatOptions as $value => $label)
                        <label class="lc-carte"><input class="lc-coche" type="checkbox" name="format[]" value="{{ $value }}" @checked(in_array($value, $filters->formats, true))>{{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            @endif

            <fieldset class="lc-groupe">
                <legend class="lc-label">National ou local</legend>
                <div class="lc-choix">
                    @foreach (['all' => 'Tous', 'national' => 'Nationaux', 'local' => 'Locaux'] as $value => $label)
                        <label class="lc-carte"><input class="lc-coche" type="radio" name="scope" value="{{ $value }}" @checked($filters->scope === $value)>{{ $label }}</label>
                    @endforeach
                    <label for="region" class="visuellement-masque">Région</label>
                    <span class="lc-select">
                        <select class="lc-champ" id="region" name="region">
                            <option value="">Toutes les régions</option>
                            @foreach ($regionOptions as $slug => $label)
                                <option value="{{ $slug }}" @selected($filters->region === $slug)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @include('public.partials.icon', ['name' => 'chevron', 'small' => true])
                    </span>
                </div>
            </fieldset>

            @if ($organizationOptions !== [])
            <fieldset class="lc-groupe" aria-describedby="organisations-aide">
                <legend class="lc-label">Membres d’une organisation</legend>
                <p class="lc-aide" id="organisations-aide">Être membre d’une organisation ne change rien au choix des articles.</p>
                <div class="lc-choix">
                    @foreach ($organizationOptions as $slug => $label)
                        <label class="lc-carte"><input class="lc-coche" type="checkbox" name="organization[]" value="{{ $slug }}" @checked(in_array((string) $slug, $filters->organizations, true))>{{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            @endif

            <fieldset class="lc-groupe">
                <legend class="lc-label">Pour les suivre</legend>
                <div class="lc-choix">
                    <label class="lc-carte"><input class="lc-coche" type="checkbox" name="newsletter" value="1" @checked($filters->newsletter)>A une infolettre</label>
                    <label class="lc-carte"><input class="lc-coche" type="checkbox" name="rss" value="1" @checked($filters->rss)>A un flux RSS</label>
                    <label class="lc-carte"><input class="lc-coche" type="checkbox" name="mastodon" value="1" @checked($filters->mastodon)>Est sur Mastodon</label>
                </div>
            </fieldset>

            <fieldset class="lc-groupe">
                <legend class="lc-label">Accès</legend>
                <div class="lc-choix">
                    <label class="lc-carte"><input class="lc-coche" type="checkbox" name="free" value="1" @checked($filters->free)>Sans les médias réservés aux abonnés</label>
                </div>
            </fieldset>

            <label class="lc-option"><input class="lc-coche" type="checkbox" name="not_yet" value="1" @checked($filters->notYet)><span><strong>Afficher aussi les médias pas encore repris</strong></span></label>

            <div class="lc-ligne actions">
                <button type="submit" class="lc-bouton lc-bouton--secondaire" data-submit>Filtrer</button>
                <a class="lc-lien" href="{{ route('media.index') }}" data-reset>Effacer les filtres</a>
            </div>
        </details>
    </form>

    <div class="resultat">
        <p class="lc-compteur" role="status" aria-live="polite" data-count>{{ $counts['visible'] }} {{ $counts['visible'] > 1 ? 'médias' : 'média' }} sur {{ $filters->notYet ? $counts['included'] + $counts['not_yet'] : $counts['included'] }}</p>
        @unless ($filters->isEmpty())<a class="lc-lien" href="{{ route('media.index') }}" data-reset>Effacer les filtres</a>@endunless
    </div>

    <div class="lc-message lc-message--info" data-empty @if ($counts['visible'] > 0) hidden @endif>
        @include('public.partials.icon', ['name' => 'chercher'])
        <div>
            <p class="lc-message-titre">Aucun média ne correspond à cette recherche.</p>
            <p>Retirez un filtre ou <a class="lc-lien" href="{{ route('media.index') }}" data-reset>voyez tous les médias</a>.</p>
        </div>
    </div>

    @foreach (collect($entries)->groupBy(fn ($e) => $e->letter()) as $letter => $group)
        <section class="letter lettre" aria-labelledby="lettre-{{ $letter === '#' ? 'autres' : $letter }}" @unless ($group->contains(fn ($e) => isset($visible[$e->id]))) hidden @endunless>
            <h2 class="lc-index" id="lettre-{{ $letter === '#' ? 'autres' : $letter }}">{{ $letter }}</h2>
            <ul class="media-list">
                @foreach ($group as $entry)
                    @php
                        $themeLabels = array_values($entry->themes);
                        $shown = array_slice($entry->themes, 0, 3, true);
                        $extra = array_slice($themeLabels, 3);
                    @endphp
                    <li class="lc-media{{ $entry->included ? '' : ' pas-encore' }}"
                        data-name="{{ $entry->searchKey() }}"
                        data-themes="{{ implode(' ', array_keys($entry->themes)) }}"
                        data-formats="{{ implode(' ', array_keys($entry->formats)) }}"
                        data-region="{{ $entry->region }}"
                        data-organizations="{{ implode(' ', array_keys($entry->organizations)) }}"
                        data-paid="{{ $entry->paywall === \App\Enums\PaywallStatus::Paid ? '1' : '0' }}"
                        data-newsletter="{{ $entry->hasNewsletter ? '1' : '0' }}"
                        data-rss="{{ $entry->hasFeed() ? '1' : '0' }}"
                        data-mastodon="{{ $entry->mastodonUrl ? '1' : '0' }}"
                        data-included="{{ $entry->included ? '1' : '0' }}"
                        @unless (isset($visible[$entry->id])) hidden @endunless>
                        <div>
                            <h3><a class="name" href="{{ route('media.show', $entry->slug) }}">{{ $entry->name }}</a></h3>
                            <ul class="lc-ligne" aria-label="Étiquettes">
                                @foreach ($shown as $slug => $label)
                                    <li><a class="lc-etiquette" href="{{ route('media.index', ['theme' => [$slug]]) }}" data-tag="theme" data-value="{{ $slug }}">{{ $label }}</a></li>
                                @endforeach
                                @if ($extra !== [])
                                    <li><span class="lc-etiquette lc-etiquette--plus" title="{{ implode(', ', $extra) }}">+{{ count($extra) }}<span class="visuellement-masque"> : {{ implode(', ', $extra) }}</span></span></li>
                                @endif
                                {{-- « Articles » seul n'apprend rien : l'étiquette de format sert quand le média fait aussi autre chose. --}}
                                @foreach (array_keys($entry->formats) === ['article'] ? [] : $entry->formats as $value => $label)
                                    <li><a class="lc-etiquette lc-etiquette--format" href="{{ route('media.index', ['format' => [$value]]) }}" data-tag="format" data-value="{{ $value }}">{{ $label }}</a></li>
                                @endforeach
                                @if ($entry->region)
                                    <li><a class="lc-etiquette lc-etiquette--local" href="{{ route('media.index', ['region' => $entry->region]) }}" data-tag="region" data-value="{{ $entry->region }}">Local : {{ $entry->regionLabel }}</a></li>
                                @endif
                                @if ($entry->countryLabel)<li><span class="lc-etiquette lc-etiquette--pays">{{ $entry->countryLabel }}</span></li>@endif
                                @if ($entry->paywall === \App\Enums\PaywallStatus::Paid)<li><span class="lc-etiquette lc-etiquette--format">Réservé aux abonnés</span></li>
                                @elseif ($entry->paywall === \App\Enums\PaywallStatus::Mixed)<li><span class="lc-etiquette lc-etiquette--format">En partie réservé aux abonnés</span></li>@endif
                                @unless ($entry->included)<li><span class="lc-etiquette lc-etiquette--attente">Pas encore repris</span></li>@endunless
                            </ul>
                            @if (! $entry->included && $entry->reason)<p class="lc-aide">{{ $entry->reason }}</p>@endif
                        </div>
                        @if ($entry->websiteUrl || $entry->newsletterUrl || $entry->hasFeed() || $entry->mastodonUrl)
                            <ul class="lc-media-liens" aria-label="Suivre {{ $entry->name }}">
                                @if ($entry->websiteUrl)<li><a class="lc-lien" href="{{ $entry->websiteUrl }}">Site</a></li>@endif
                                @if ($entry->newsletterUrl)<li><a class="lc-lien" href="{{ $entry->newsletterUrl }}">S’abonner à son infolettre</a></li>@endif
                                @if ($entry->feedUrl)<li><a class="lc-lien" href="{{ $entry->feedUrl }}">Flux RSS</a></li>@endif
                                @if ($entry->podcastUrl)<li><a class="lc-lien" href="{{ $entry->podcastUrl }}">Flux du podcast</a></li>@endif
                                @if ($entry->videoUrl)<li><a class="lc-lien" href="{{ $entry->videoUrl }}">Flux vidéo</a></li>@endif
                                @if ($entry->mastodonUrl)<li><a class="lc-lien" href="{{ $entry->mastodonUrl }}" rel="noopener">Mastodon</a></li>@endif
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <section class="questions lc-texte" aria-labelledby="questions">
        <h2 id="questions">Questions fréquentes</h2>
        @foreach ($questions as $item)
            <h3>{{ $item['question'] }}</h3>
            <p>{!! \App\Domain\Media\DirectoryQuestions::answerHtml($item) !!}</p>
        @endforeach
        <p class="lc-aide">Vous faites partie d’un média “Pas encore repris” ? Sa fiche dit ce qui manque à son flux. Quand c’est réglé, <a class="lc-lien" href="mailto:{{ config('lacrue.contact_email') }}">écrivez-nous</a>.</p>
    </section>

    {{-- Filtrage instantané ; sans JavaScript, le formulaire recharge la page filtrée par le serveur. --}}
    <script nonce="{{ $cspNonce ?? '' }}">
    (function () {
        var form = document.querySelector('[data-filters]');
        if (!form || !window.URLSearchParams || !window.history) { return; }
        var items = Array.prototype.slice.call(document.querySelectorAll('.media-list > li'));
        var sections = Array.prototype.slice.call(document.querySelectorAll('section.letter'));
        var count = document.querySelector('[data-count]');
        var empty = document.querySelector('[data-empty]');
        var active = document.querySelector('[data-active-count]');
        var totals = { included: {{ $counts['included'] }}, all: {{ $counts['included'] + $counts['not_yet'] }} };
        var region = form.querySelector('#region');
        var timer = null;

        function fold(text) {
            return text.replace(/œ/g, 'oe').replace(/æ/g, 'ae').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
        }
        function checked(name) {
            return Array.prototype.slice.call(form.querySelectorAll('input[name="' + name + '"]:checked')).map(function (i) { return i.value; });
        }
        function intersects(list, values) {
            return values.some(function (v) { return list.indexOf(v) !== -1; });
        }

        function apply() {
            var q = fold(form.q.value);
            var themes = checked('theme[]');
            var formats = checked('format[]');
            var organizations = checked('organization[]');
            var scope = (checked('scope')[0] || 'all');
            var reg = region.value;
            if (reg) { scope = 'local'; }
            var newsletter = checked('newsletter').length > 0;
            var rss = checked('rss').length > 0;
            var mastodon = checked('mastodon').length > 0;
            var free = checked('free').length > 0;
            var notYet = checked('not_yet').length > 0;
            var shown = 0;

            items.forEach(function (li) {
                var d = li.dataset;
                var ok = (d.included === '1' || notYet)
                    && (q === '' || d.name.indexOf(q) !== -1)
                    && (themes.length === 0 || intersects(d.themes.split(' '), themes))
                    && (formats.length === 0 || intersects(d.formats.split(' '), formats))
                    && (organizations.length === 0 || intersects(d.organizations.split(' '), organizations))
                    && (scope === 'all' || (scope === 'national' ? d.region === '' : (d.region !== '' && (reg === '' || d.region === reg))))
                    && (!newsletter || d.newsletter === '1')
                    && (!rss || d.rss === '1')
                    && (!mastodon || d.mastodon === '1')
                    && (!free || d.paid !== '1');
                li.hidden = !ok;
                if (ok) { shown++; }
            });
            sections.forEach(function (s) { s.hidden = !s.querySelector('.media-list > li:not([hidden])'); });

            var total = notYet ? totals.all : totals.included;
            count.textContent = shown + (shown > 1 ? ' médias' : ' média') + ' sur ' + total;
            empty.hidden = shown > 0;
            var n = themes.length + formats.length + organizations.length + (scope !== 'all' ? 1 : 0) + (newsletter ? 1 : 0) + (free ? 1 : 0) + (rss ? 1 : 0) + (mastodon ? 1 : 0);
            active.textContent = n > 0 ? ' (' + n + ')' : '';

            var params = new URLSearchParams();
            new FormData(form).forEach(function (value, key) {
                if (value === '' || (key === 'scope' && value === 'all')) { return; }
                params.append(key, value);
            });
            var query = params.toString();
            history.replaceState(null, '', location.pathname + (query ? '?' + query : ''));
        }

        form.addEventListener('change', function (e) {
            if (e.target === region && region.value) {
                form.querySelector('input[name="scope"][value="local"]').checked = true;
            }
            if (e.target.name === 'scope' && e.target.value !== 'local') { region.value = ''; }
            apply();
        });
        form.q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(apply, 120); });
        form.addEventListener('submit', function (e) { e.preventDefault(); apply(); });

        document.addEventListener('click', function (e) {
            var link = e.target.closest ? e.target.closest('a[data-tag], a[data-reset]') : null;
            if (!link) { return; }
            e.preventDefault();
            if (link.hasAttribute('data-reset')) {
                form.reset();
                Array.prototype.slice.call(form.querySelectorAll('input[type="checkbox"]')).forEach(function (i) { i.checked = false; });
                form.querySelector('input[name="scope"][value="all"]').checked = true;
                form.q.value = '';
                region.value = '';
            } else if (link.dataset.tag === 'region') {
                region.value = link.dataset.value;
                form.querySelector('input[name="scope"][value="local"]').checked = true;
            } else {
                var box = form.querySelector('input[name="' + link.dataset.tag + '[]"][value="' + link.dataset.value + '"]');
                if (box) { box.checked = true; }
            }
            form.querySelector('details').open = true;
            apply();
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        Array.prototype.slice.call(form.querySelectorAll('[data-submit]')).forEach(function (b) {
            if (b.closest('.actions')) { b.hidden = true; }
        });
    })();
    </script>
@endsection
