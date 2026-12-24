@extends('admin.layout')

@section('title', 'Suivi des médias')

@push('styles')
<style>
    .tabs { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0; margin: 1rem 0; list-style: none; }
    .tabs a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 .9rem; border: 1px solid var(--rule); background: var(--sheet); text-decoration: none; color: var(--ink); font: 700 .95rem/1 var(--titre); }
    .tabs a[aria-current="page"] { border: 2px solid var(--ink); }
    .cards { list-style: none; margin: 0; padding: 0; display: grid; gap: .75rem; }
    .card { background: var(--sheet); border: 1px solid var(--rule); padding: 1rem; display: grid; gap: 1rem; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); scroll-margin-top: 1rem; }
    .card > * { min-width: 0; }
    .card h2 { font: 700 1.15rem/1.3 var(--titre); margin: 0 0 .25rem; }
    .badge { display: inline-block; padding: .1rem .5rem; border: 2px solid currentColor; font: 700 .8rem/1.4 var(--titre); text-transform: uppercase; }
    .badge-to_follow { color: var(--stamp); }
    .badge-included { color: var(--ok); }
    .badge-excluded { color: var(--muted); border-style: dashed; }
    .badge-watch { color: var(--stamp); }
    .badge-alert { color: var(--stamp); border-width: 3px; }
    .internal { border: 1px dashed var(--muted); padding: .6rem; margin: 0; display: grid; gap: .6rem; }
    .internal legend { font: 700 .9rem/1.2 var(--titre); padding: 0 .25rem; }
    .reason { margin: .5rem 0 0; }
    .reason strong { display: block; }
    .advice { color: var(--muted); font-size: .95rem; margin: .25rem 0 0; }
    .card form { display: grid; gap: .6rem; }
    .card label { display: grid; gap: .25rem; font: 700 .85rem/1.2 var(--titre); }
    .card textarea { font: 400 1rem/1.4 var(--texte); min-height: 4.5rem; padding: .4rem .5rem; border: 1px solid var(--muted); background: #fff; }
    .check { display: flex !important; align-items: center; gap: .5rem; min-height: 44px; }
    .check input { width: 1.2rem; height: 1.2rem; min-height: 0; }
    .feeds { margin-top: .75rem; }
    .feeds summary { cursor: pointer; min-height: 44px; display: flex; align-items: center; font: 700 .95rem/1 var(--titre); }
    .feed-form { border-top: 1px solid var(--rule); padding-top: .6rem; margin-top: .6rem; }
    .new-media { background: var(--sheet); border: 1px solid var(--rule); padding: 1rem; margin: 1rem 0; }
    .new-media form { display: grid; gap: .6rem; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); align-items: end; }
    .new-media label { display: grid; gap: .25rem; font: 700 .85rem/1.2 var(--titre); }
    @media (max-width: 800px) { .card { grid-template-columns: minmax(0, 1fr); } }
</style>
@endpush

@section('content')
    <h1>Suivi des médias</h1>
    <p class="muted">
        Un média est « à suivre » quand on ne peut pas reprendre ses articles : pas de flux, flux cassé, vide ou muet. Le statut se met à jour seul
        après chaque collecte : un flux qui redevient lisible repasse « repris ». La raison et le conseil viennent du diagnostic, et seront publiés sur la fiche du média.
        La note de l’équipe et le suivi des revues (indépendance, dates) ne sont jamais publiés.
    </p>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <p><a href="{{ route('admin.follow-up.export') }}">Télécharger la liste de tous les médias (CSV, pour un tableur)</a> · <a href="{{ route('media.index') }}">Voir la page publique</a></p>

    <details class="new-media">
        <summary>Ajouter un média</summary>
        <form method="post" action="{{ route('admin.follow-up.store') }}">
            @csrf
            <label for="new-name">Nom <input id="new-name" name="name" required maxlength="150" value="{{ old('name') }}"></label>
            <label for="new-site">Site <input type="url" id="new-site" name="website_url" required placeholder="https://…" value="{{ old('website_url') }}"></label>
            <label for="new-country">Pays
                <select id="new-country" name="country">
                    @foreach ((array) config('lacrue.country_labels') as $code => $label)<option value="{{ $code }}" @selected(old('country', 'FR') === $code)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <label for="new-feed">Flux RSS (facultatif) <input type="url" id="new-feed" name="feed_url" placeholder="https://…" value="{{ old('feed_url') }}"></label>
            <div><button type="submit">Ajouter</button></div>
        </form>
    </details>

    <ul class="tabs" aria-label="Filtrer par statut">
        @foreach (['to_follow' => 'À suivre', 'excluded' => 'Écartés', 'included' => 'Repris', 'tous' => 'Tous'] as $value => $label)
            <li><a href="{{ route('admin.follow-up', ['statut' => $value]) }}" @if ($independence === null && $filter === $value) aria-current="page" @endif>
                {{ $label }} ({{ $value === 'tous' ? $counts->sum() : ($counts[$value] ?? 0) }})
            </a></li>
        @endforeach
    </ul>
    <ul class="tabs" aria-label="Filtrer par indépendance (suivi interne)">
        @foreach (['watch', 'alert'] as $value)
            <li><a href="{{ route('admin.follow-up', ['independance' => $value]) }}" @if ($independence?->value === $value) aria-current="page" @endif>
                Indépendance : {{ mb_strtolower($independenceLabels[$value]) }} ({{ $independenceCounts[$value] ?? 0 }})
            </a></li>
        @endforeach
    </ul>

    @if ($media->isEmpty())
        <p>Aucun média avec ce statut.</p>
    @else
        <ol class="cards">
            @foreach ($media as $item)
                @php($reason = $reasons[$item->id] ?? null)
                <li class="card" id="media-{{ $item->id }}">
                    <div>
                        <h2><a href="{{ $item->website_url }}">{{ $item->name }}</a> <a href="{{ route('media.show', $item) }}" class="muted" style="font-size: .85rem">fiche publique</a> <a href="{{ route('admin.media.edit', $item) }}" class="muted" style="font-size: .85rem">modifier la fiche</a></h2>
                        <span class="badge badge-{{ $item->follow_status?->value }}">{{ $item->follow_status?->label() ?? 'Non évalué' }}</span>
                        <span class="badge">Score {{ $scores[$item->id] ?? 0 }}/100</span>
                        @if ($item->independence_status && $item->independence_status !== App\Enums\IndependenceStatus::Ok)
                            <span class="badge badge-{{ $item->independence_status->value }}">Indépendance : {{ mb_strtolower($item->independence_status->label()) }}</span>
                        @endif
                        <span class="muted">{{ $item->country }}{{ $item->organizations->isEmpty() ? '' : ' · '.$item->organizations->pluck('name')->implode(', ') }}{{ $item->has_newsletter ? ' · infolettre' : '' }}</span>
                        @if ($item->follow_status === App\Enums\FollowStatus::Excluded)
                            <p class="reason"><strong>Écarté :</strong> {{ $item->excluded_reason }}</p>
                        @elseif ($reason)
                            <p class="reason"><strong>{{ $reason['level_label'] }} · {{ $reason['label'] }}</strong> {{ $reason['text'] }}</p>
                            @if ($reason['advice'] !== '')<p class="advice">{{ $reason['advice'] }}</p>@endif
                        @endif
                        @foreach (App\Domain\Media\UnfollowedChannels::of($item->social_links, $item->feeds->pluck('url')) as $channel)
                            <p class="advice">Chaîne {{ $channel['platform'] }} dans les réseaux, pas suivie comme flux : <a href="{{ $channel['url'] }}">{{ $channel['url'] }}</a></p>
                        @endforeach
                        <details class="feeds" @if ($item->feeds->isEmpty()) open @endif>
                            <summary>Flux ({{ $item->feeds->count() }})</summary>
                            @foreach ($item->feeds as $feed)
                                <form method="post" action="{{ route('admin.feeds.update', $feed) }}" class="feed-form">
                                    @csrf
                                    <label for="feed-url-{{ $feed->id }}">Adresse
                                        <input type="url" id="feed-url-{{ $feed->id }}" name="url" value="{{ $feed->url }}" required>
                                    </label>
                                    <label for="feed-format-{{ $feed->id }}">Format par défaut
                                        <select id="feed-format-{{ $feed->id }}" name="default_format">
                                            @foreach ($formats as $value => $label)<option value="{{ $value }}" @selected(($feed->default_format?->value ?? '') === $value)>{{ $label }}</option>@endforeach
                                        </select>
                                    </label>
                                    <label for="feed-genre-{{ $feed->id }}">Genre déclaré par ce flux (flux de rubrique “Enquêtes”)
                                        <select id="feed-genre-{{ $feed->id }}" name="default_genre">
                                            @foreach ($genres as $value => $label)<option value="{{ $value }}" @selected(($feed->default_genre ?? '') === $value)>{{ $label }}</option>@endforeach
                                        </select>
                                    </label>
                                    <label for="feed-theme-{{ $feed->id }}">Thème des articles qu’aucun mot ne range (flux d’une série au sujet stable)
                                        <select id="feed-theme-{{ $feed->id }}" name="default_theme">
                                            @foreach ($feedThemes as $value => $label)<option value="{{ $value }}" @selected(($feed->default_theme ?? '') === $value)>{{ $label }}</option>@endforeach
                                        </select>
                                    </label>
                                    <label for="feed-paywalled-{{ $feed->id }}">Statut payant de ses articles quand le flux ne le dit pas (média mixte)
                                        <select id="feed-paywalled-{{ $feed->id }}" name="default_paywalled">
                                            <option value="" @selected($feed->default_paywalled === null)>Rien de déclaré</option>
                                            <option value="yes" @selected($feed->default_paywalled?->value === 'yes')>Réservés aux abonnés</option>
                                            <option value="no" @selected($feed->default_paywalled?->value === 'no')>En accès libre</option>
                                        </select>
                                    </label>
                                    <label for="feed-excluded-{{ $feed->id }}">Adresses à ne pas collecter (débuts de chemin, séparés par des virgules, par exemple “/en/”)
                                        <input type="text" id="feed-excluded-{{ $feed->id }}" name="excluded_paths" value="{{ implode(', ', $feed->excluded_paths ?? []) }}" placeholder="/en/" autocomplete="off" spellcheck="false" maxlength="1010">
                                    </label>
                                    <label class="check"><input type="checkbox" name="outside_letters" value="1" @checked($feed->outside_letters)> Hors lettres : ce flux reprend les articles du site sur une plateforme (il reste sur la fiche)</label>
                                    <label for="feed-max-size-{{ $feed->id }}">Taille maximale du flux, en Mo (vide : la limite commune de {{ intdiv((int) config('lacrue.fetch.max_bytes'), 1024 * 1024) }} Mo ; {{ \App\Models\Feed::MAX_SIZE_MB_CEILING }} au plus)
                                        <input type="number" id="feed-max-size-{{ $feed->id }}" name="max_size_mb" value="{{ $feed->max_size_mb }}" min="1" max="{{ \App\Models\Feed::MAX_SIZE_MB_CEILING }}" inputmode="numeric">
                                    </label>
                                    @if ($item->region)
                                        <label class="check"><input type="checkbox" name="outside_media_region" value="1" @checked($feed->outside_media_region)> Rubrique “Ailleurs” : ses articles ne reçoivent pas la région du média</label>
                                    @endif
                                    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($feed->is_active)> Lu par la collecte</label>
                                    <div><button type="submit">Enregistrer ce flux</button></div>
                                </form>
                            @endforeach
                            <form method="post" action="{{ route('admin.feeds.store', $item) }}" class="feed-form">
                                @csrf
                                <label for="new-feed-{{ $item->id }}">Ajouter un flux (podcast, vidéo, autre rubrique)
                                    <input type="url" id="new-feed-{{ $item->id }}" name="url" required placeholder="https://…" inputmode="url">
                                </label>
                                <label for="new-format-{{ $item->id }}">Format par défaut
                                    <select id="new-format-{{ $item->id }}" name="default_format">
                                        @foreach ($formats as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select>
                                </label>
                                <label for="new-genre-{{ $item->id }}">Genre déclaré par ce flux
                                    <select id="new-genre-{{ $item->id }}" name="default_genre">
                                        @foreach ($genres as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="check"><input type="checkbox" name="outside_letters" value="1"> Hors lettres : ce flux reprend les articles du site sur une plateforme (il reste sur la fiche)</label>
                                @if ($item->region)
                                    <label class="check"><input type="checkbox" name="outside_media_region" value="1"> Rubrique “Ailleurs” : ses articles ne reçoivent pas la région du média</label>
                                @endif
                                <div><button type="submit">Tester et ajouter</button></div>
                            </form>
                        </details>
                    </div>
                    <form method="post" action="{{ route('admin.follow-up.update', $item) }}">
                        @csrf
                        <label for="description-{{ $item->id }}">Présentation du média (publiée, 300 caractères au plus)
                            <textarea id="description-{{ $item->id }}" name="description" maxlength="300">{{ $item->description }}</textarea>
                        </label>
                        <label for="newsletter-{{ $item->id }}">Inscription à son infolettre (adresse)
                            <input type="url" id="newsletter-{{ $item->id }}" name="newsletter_url" value="{{ $item->newsletter_url }}" inputmode="url">
                        </label>
                        <label for="mastodon-{{ $item->id }}">Compte Mastodon (adresse)
                            <input type="url" id="mastodon-{{ $item->id }}" name="mastodon_url" value="{{ $item->mastodon_url }}" inputmode="url" placeholder="https://instance/@compte">
                        </label>
                        <label for="donation-{{ $item->id }}">Page de don (adresse)
                            <input type="url" id="donation-{{ $item->id }}" name="donation_url" value="{{ $item->donation_url }}" inputmode="url">
                        </label>
                        <label for="subscription-{{ $item->id }}">Page d’abonnement payant, numérique ou papier (adresse)
                            <input type="url" id="subscription-{{ $item->id }}" name="subscription_url" value="{{ $item->subscription_url }}" inputmode="url">
                        </label>
                        <label for="social-{{ $item->id }}">Autres réseaux sociaux (une adresse par ligne)
                            <small id="social-hint-{{ $item->id }}">Bluesky, YouTube, Instagram, Facebook, LinkedIn… : le réseau se reconnaît à l’adresse. Dix au plus.</small>
                            <textarea id="social-{{ $item->id }}" name="social_links" rows="3" inputmode="url" aria-describedby="social-hint-{{ $item->id }}">{{ implode("\n", $item->social_links ?? []) }}</textarea>
                        </label>
                        <label for="logo-{{ $item->id }}">Logo (adresse d’une image JPEG, PNG, WebP ou GIF)
                            <small id="logo-hint-{{ $item->id }}">Copié, recadré et entouré d’une marge par l’instance dans les minutes qui suivent, puis affiché sur la fiche publique depuis l’instance : le site du média ne voit pas les visiteurs.</small>
                            <input type="url" id="logo-{{ $item->id }}" name="logo_url" value="{{ $item->logo_url }}" inputmode="url" aria-describedby="logo-hint-{{ $item->id }}">
                        </label>
                        <label for="favicon-{{ $item->id }}">Favicon (adresse d’une image PNG, JPEG, WebP ou GIF, ou d’un ICO qui contient un PNG ; pas de SVG)
                            <small id="favicon-hint-{{ $item->id }}">De préférence l’icône « apple-touch-icon » du site (180 px). Copiée par l’instance, pas encore affichée.</small>
                            <input type="url" id="favicon-{{ $item->id }}" name="favicon_url" value="{{ $item->favicon_url }}" inputmode="url" aria-describedby="favicon-hint-{{ $item->id }}">
                        </label>
                        <label for="zones-{{ $item->id }}">Zones d’un média local (publiées sur la fiche)
                            <small id="zones-hint-{{ $item->id }}">Codes ISO 3166-2 séparés par des virgules : FR-38 (Isère), BE-WLG (Liège), CH-GE (Genève), QC-06 (Montréal). Vide pour un média national. Un pays absent s’ajoute d’abord dans data/lieux.json.@if ($item->subdivisions) Actuellement : {{ implode(', ', app(App\Domain\Media\Subdivisions::class)->labels($item->subdivisions)) }}.@endif</small>
                            <input type="text" id="zones-{{ $item->id }}" name="subdivisions" value="{{ old('subdivisions', implode(', ', $item->subdivisions ?? [])) }}" aria-describedby="zones-hint-{{ $item->id }}">
                        </label>
                        <label for="note-{{ $item->id }}">Note de l’équipe (non publiée)
                            <small id="note-hint-{{ $item->id }}">Ne nommez personne : écrivez « la rédaction », « la personne chargée des partenariats »… (registre vie privée).</small>
                            <textarea id="note-{{ $item->id }}" name="team_note" aria-describedby="note-hint-{{ $item->id }}">{{ old('team_note', $item->team_note) }}</textarea>
                        </label>
                        <fieldset class="internal">
                            <legend>Prise de contact (non publiée)</legend>
                            <label for="outreach-{{ $item->id }}">À leur dire
                                <small id="outreach-hint-{{ $item->id }}">Ce qu’on veut dire au média quand on lui écrira, le plus important d’abord : améliorations de son flux, lien cassé, point d’accroche. Ne nommez personne.</small>
                                <textarea id="outreach-{{ $item->id }}" name="outreach_note" rows="4" aria-describedby="outreach-hint-{{ $item->id }}">{{ old('outreach_note', $item->outreach_note) }}</textarea>
                            </label>
                            <label for="contact-url-{{ $item->id }}">Page de contact du média
                                <small id="contact-url-hint-{{ $item->id }}">Adresse de sa page de contact, ou adresse email générique qu’il publie (contact@…). Jamais l’adresse d’une personne : les contacts nominatifs restent hors de La Crue.</small>
                                <input type="text" id="contact-url-{{ $item->id }}" name="contact_url" value="{{ old('contact_url', $item->contact_url) }}" aria-describedby="contact-url-hint-{{ $item->id }}">
                            </label>
                        </fieldset>
                        <label for="contact-{{ $item->id }}">Dernier contact avec le média
                            <input type="date" id="contact-{{ $item->id }}" name="last_contacted_at" value="{{ $item->last_contacted_at?->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}">
                        </label>
                        <fieldset class="internal">
                            <legend>Suivi des revues (non publié)</legend>
                            <label for="independence-{{ $item->id }}">Indépendance
                                <small id="independence-hint-{{ $item->id }}">Le détail (propriétaires, financement, sources) va dans la note de l’équipe.</small>
                                <select id="independence-{{ $item->id }}" name="independence_status" aria-describedby="independence-hint-{{ $item->id }}">
                                    <option value="">Pas encore vérifiée</option>
                                    @foreach ($independenceLabels as $value => $label)<option value="{{ $value }}" @selected($item->independence_status?->value === $value)>{{ $label }}</option>@endforeach
                                </select>
                            </label>
                            <label for="independence-date-{{ $item->id }}">Date de la vérification d’indépendance
                                <input type="date" id="independence-date-{{ $item->id }}" name="independence_checked_at" value="{{ $item->independence_checked_at?->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}">
                            </label>
                            <label for="reviewed-{{ $item->id }}">Dernière revue de la fiche
                                <input type="date" id="reviewed-{{ $item->id }}" name="reviewed_at" value="{{ $item->reviewed_at?->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}">
                            </label>
                        </fieldset>
                        <label class="check"><input type="checkbox" name="exclude" value="1" @checked($item->follow_status === App\Enums\FollowStatus::Excluded)> Écarter ce média</label>
                        <label for="excluded-{{ $item->id }}">Raison de l’écart (interne ; la fiche n’est plus publiée)
                            <textarea id="excluded-{{ $item->id }}" name="excluded_reason">{{ $item->excluded_reason }}</textarea>
                        </label>
                        <div><button type="submit">Enregistrer</button></div>
                    </form>
                </li>
            @endforeach
        </ol>
    @endif
@endsection
