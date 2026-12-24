{{--
    Fiche d'identité du média, en groupes : le média, le suivre, le soutenir.
    Pour l'enrichir : une ligne <dt>/<dd> dans le groupe qui convient, ou un nouveau groupe
    <div class="identite-groupe"> avec son <h3> ; une ligne sans donnée ne s'affiche pas,
    sauf quand l'absence est une information (« Pas d'infolettre connue »).
--}}
<section class="part identite" aria-labelledby="identite">
    <h2 id="identite">{{ $media->name }} en bref</h2>

    <div class="identite-groupe">
        <h3>Le média</h3>
        <dl class="fiche-faits">
            <dt class="lc-libelle">Site</dt>
            <dd><a class="lc-lien" href="{{ $media->website_url }}">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($media->website_url, '/')) }}</a></dd>
            @if ($media->country)
                <dt class="lc-libelle">Pays</dt>
                <dd>{{ config('lacrue.country_labels')[$media->country] ?? $media->country }}{{ $region ? ' · '.$region : '' }}</dd>
            @endif
            @if ($zones ?? [])
                <dt class="lc-libelle">Média local</dt>
                <dd>{{ implode(', ', $zones) }}</dd>
            @endif
            @if ($themes)
                <dt class="lc-libelle">{{ count($themes) > 1 ? 'Thèmes' : 'Thème' }}</dt>
                <dd>{{ implode(', ', $themes) }}</dd>
            @endif
            @if ($media->organizations->isNotEmpty())
                <dt class="lc-libelle">Membre de</dt>
                <dd>
                    <ul class="reseaux">
                        @foreach ($media->organizations as $organization)
                            <li>
                                @if ($organization->website_url)<a class="lc-lien" href="{{ $organization->website_url }}" rel="noopener">{{ $organization->name }}</a>@else{{ $organization->name }}@endif
                                · <a class="lc-lien" href="{{ route('media.index', ['organization' => [$organization->slug]]) }}">ses médias<span class="visually-hidden"> dans l’annuaire : {{ $organization->name }}</span></a>
                            </li>
                        @endforeach
                    </ul>
                    <p class="lc-aide">Cela ne change rien au choix des articles.</p>
                </dd>
            @endif
            @if ($media->paywall_status)
                <dt class="lc-libelle">Accès</dt>
                <dd>{{ $media->paywall_status->sentence() }}</dd>
            @endif
            <dt class="lc-libelle">Ces 30 derniers jours</dt>
            <dd>{{ $recentCount }} {{ $recentCount > 1 ? 'articles reçus' : 'article reçu' }}</dd>
        </dl>
    </div>

    <div class="identite-groupe">
        <h3>Suivre {{ $media->name }}</h3>
        <dl class="fiche-faits">
            <dt class="lc-libelle">Infolettre</dt>
            <dd>
                @if ($media->newsletter_url)<a class="lc-lien" href="{{ $media->newsletter_url }}">S’abonner à l’infolettre {{ $nameOf }}</a>
                @elseif ($media->has_newsletter)Oui, sur <a class="lc-lien" href="{{ $media->website_url }}">son site</a>
                @else Pas d’infolettre connue @endif
            </dd>
            <dt class="lc-libelle">Réseaux sociaux</dt>
            <dd>
                @if ($socials === [])Pas de compte connu
                @else
                    <ul class="reseaux">
                        @foreach ($socials as $social)
                            <li>{{ $social['label'] }} : <a class="lc-lien" href="{{ $social['url'] }}" rel="noopener">{{ $social['label'] === 'Mastodon' ? $social['text'] : preg_replace('#^https://(www\.)?#', '', rtrim($social['url'], '/')) }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </dd>
            <dt class="lc-libelle">Flux RSS</dt>
            <dd>
                @if ($feeds)
                    <ul class="feeds">
                        @foreach ($feeds as $f)
                            <li>
                                <span class="feed-kind">{{ $f['label'] }}</span>
                                <a class="lc-lien" href="{{ $f['url'] }}">{{ $f['url'] }}</a>
                                @if ($f['inactiveSince'])<span class="feed-inactive">Inactif, rien de nouveau depuis {{ $f['inactiveSince'] }}</span>@endif
                                <button type="button" class="lc-bouton lc-bouton--secondaire copy" data-copy="{{ $f['url'] }}" hidden>Copier<span class="visually-hidden"> l’adresse du flux : {{ mb_strtolower($f['label']) }}</span></button>
                            </li>
                        @endforeach
                    </ul>
                    <p class="copy-status visually-hidden" role="status" data-copy-status></p>
                @else Pas de flux connu @endif
            </dd>
        </dl>
    </div>

    @if ($media->donation_url || $media->subscription_url)
        <div class="identite-groupe">
            <h3>Soutenir {{ $media->name }}</h3>
            <dl class="fiche-faits">
                @if ($media->donation_url)
                    <dt class="lc-libelle">Don</dt>
                    <dd><a class="lc-lien" href="{{ $media->donation_url }}" rel="noopener">Faire un don {{ $nameTo }}</a></dd>
                @endif
                @if ($media->subscription_url)
                    <dt class="lc-libelle">Abonnement</dt>
                    <dd><a class="lc-lien" href="{{ $media->subscription_url }}" rel="noopener">S’abonner (numérique ou papier)</a></dd>
                @endif
            </dl>
        </div>
    @endif
</section>
