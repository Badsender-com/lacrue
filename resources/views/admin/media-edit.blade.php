@extends('admin.layout')

@section('title', 'Fiche de '.$media->name)

@push('styles')
<style>
    .sheet-form { display: grid; gap: 1.25rem; max-width: 48rem; }
    .sheet-form fieldset { border: 1px solid var(--rule); background: var(--sheet); padding: 1rem; margin: 0; display: grid; gap: .9rem; }
    .sheet-form legend { font: 700 1.1rem/1.2 var(--titre); padding: 0 .25rem; }
    .field { display: grid; gap: .3rem; }
    .field > label { font: 700 .95rem/1.25 var(--titre); }
    .field small { color: var(--muted); }
    .field input:not([type="checkbox"]), .field select, .field textarea { width: 100%; }
    .field textarea { font: 400 1rem/1.4 var(--texte); min-height: 5rem; padding: .4rem .5rem; border: 2px solid var(--muted); background: #fff; color: var(--ink); }
    [aria-invalid="true"] { border-color: var(--stamp) !important; }
    .check { display: flex; align-items: center; gap: .5rem; min-height: 44px; font: 700 .95rem/1.25 var(--titre); }
    .check input { width: 1.4rem; height: 1.4rem; min-height: 0; }
    .sheet-form .organizations { background: none; gap: .25rem; }
    .organizations legend { font-size: .95rem; }
    .errors a { color: var(--stamp); }
    .actions { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; }
</style>
@endpush

@php
    // Message d'erreur d'un champ, y compris pour une ligne d'une liste (social_links.2, themes.0).
    $fieldError = fn (string $field): ?string => $errors->first($field) ?: ($errors->first($field.'.*') ?: null);
    $describedBy = fn (string $field, bool $hint = true): string => trim(($hint ? $field.'-hint ' : '').($fieldError($field) ? $field.'-error' : ''));
    // Après une erreur, le formulaire montre ce qui avait été saisi.
    $value = fn (string $field, mixed $current): mixed => $errors->any() ? old($field) : $current;
    $chosenOrganizations = $errors->any() ? array_map(strval(...), array_filter((array) old('organizations', []), is_scalar(...))) : $media->organizations->pluck('slug')->all();
    $chosenThemes = $errors->any() ? array_values((array) old('themes', [])) : $media->themes->pluck('theme')->all();
@endphp

@section('content')
    <p><a href="{{ route('admin.follow-up', ['statut' => 'tous']) }}#media-{{ $media->id }}">Retour au suivi</a> · <a href="{{ route('media.show', $media) }}">Voir la fiche publique</a></p>
    <h1>Fiche de {{ $media->name }}</h1>
    <p class="muted">
        Ces informations sont publiques : elles paraissent sur la fiche du média et, pour le nom, le logo et les liens de soutien, dans les lettres.
        Chaque modification est notée au journal. La note de l’équipe, l’indépendance et l’écart d’un média se règlent dans le suivi.
    </p>

    @if ($listedDomains->isNotEmpty())
        <div class="errors" role="alert" id="reputation">
            <p><strong>Liens écartés des lettres :</strong> ce média renvoie vers un domaine inscrit sur une liste de spam ou d’hameçonnage. Ses liens vers ce domaine ne partent plus dans les lettres tant qu’il y reste ; le site a peut-être été piraté.</p>
            <ul>
                @foreach ($listedDomains as $check)
                    <li>{{ $check->domain }} : {{ implode(', ', $check->listed_on ?? []) }}@if ($check->listed_since), depuis le {{ $check->listed_since->timezone(config('lacrue.timezone'))->format('d/m/Y H:i') }}@endif</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert" tabindex="-1" id="errors">
            <p><strong>La fiche n’a pas été enregistrée. À corriger :</strong></p>
            <ul>
                @foreach ($errors->getMessages() as $key => $messages)
                    <li><a href="#{{ Str::before($key, '.') === 'themes' ? 'themes-0' : Str::before($key, '.') }}">{{ $messages[0] }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ route('admin.media.save', $media) }}" class="sheet-form" novalidate>
        @csrf

        <fieldset>
            <legend>Identité</legend>
            <div class="field">
                <label for="name">Nom</label>
                <input id="name" name="name" required maxlength="150" value="{{ $value('name', $media->name) }}" @if ($fieldError('name')) aria-invalid="true" aria-describedby="name-error" @endif>
                @if ($fieldError('name'))<p class="error-text" id="name-error">{{ $fieldError('name') }}</p>@endif
            </div>
            <div class="field">
                <label for="website_url">Site (adresse)</label>
                <input type="url" id="website_url" name="website_url" required inputmode="url" value="{{ $value('website_url', $media->website_url) }}" @if ($fieldError('website_url')) aria-invalid="true" aria-describedby="website_url-error" @endif>
                @if ($fieldError('website_url'))<p class="error-text" id="website_url-error">{{ $fieldError('website_url') }}</p>@endif
            </div>
            <div class="field">
                <label for="description">Présentation du média</label>
                <small id="description-hint">300 caractères au plus.</small>
                <textarea id="description" name="description" maxlength="300" aria-describedby="{{ $describedBy('description') }}" @if ($fieldError('description')) aria-invalid="true" @endif>{{ $value('description', $media->description) }}</textarea>
                @if ($fieldError('description'))<p class="error-text" id="description-error">{{ $fieldError('description') }}</p>@endif
            </div>
            <div class="field">
                <label for="country">Pays</label>
                <select id="country" name="country" @if ($fieldError('country')) aria-invalid="true" aria-describedby="country-error" @endif>
                    @foreach ($countries as $code => $label)<option value="{{ $code }}" @selected($value('country', $media->country) === $code)>{{ $label }}</option>@endforeach
                </select>
                @if ($fieldError('country'))<p class="error-text" id="country-error">{{ $fieldError('country') }}</p>@endif
            </div>
            <div class="field">
                <label for="region">Région d’un média local</label>
                <small id="region-hint">Ses articles reçoivent cette région. Vide pour un média national.</small>
                <select id="region" name="region" aria-describedby="{{ $describedBy('region') }}" @if ($fieldError('region')) aria-invalid="true" @endif>
                    <option value="">Aucune : média national</option>
                    @foreach ($regions as $slug => $label)<option value="{{ $slug }}" @selected($value('region', $media->region) === $slug)>{{ $label }}</option>@endforeach
                </select>
                @if ($fieldError('region'))<p class="error-text" id="region-error">{{ $fieldError('region') }}</p>@endif
            </div>
            <div class="field">
                <label for="subdivisions">Zones d’un média local</label>
                <small id="subdivisions-hint">Codes ISO 3166-2 séparés par des virgules : FR-38 (Isère), BE-WLG (Liège), CH-GE (Genève), QC-06 (Montréal). Vide pour un média national. Un pays absent s’ajoute d’abord dans data/lieux.json.@if ($zoneLabels) Actuellement : {{ implode(', ', $zoneLabels) }}.@endif</small>
                <input type="text" id="subdivisions" name="subdivisions" autocomplete="off" spellcheck="false" value="{{ $value('subdivisions', implode(', ', $media->subdivisions ?? [])) }}" aria-describedby="{{ $describedBy('subdivisions') }}" @if ($fieldError('subdivisions')) aria-invalid="true" @endif>
                @if ($fieldError('subdivisions'))<p class="error-text" id="subdivisions-error">{{ $fieldError('subdivisions') }}</p>@endif
            </div>
            <fieldset class="organizations" id="organizations" @if ($fieldError('organizations')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('organizations') }}">
                <legend>Membre de</legend>
                <small id="organizations-hint">Organisations dont le média est membre, d’après leur site ou le sien. Publié sur sa fiche ; sans effet sur le choix des articles. <a href="{{ route('admin.organizations') }}">Ajouter ou modifier une organisation</a></small>
                @forelse ($organizations as $slug => $label)
                    <label class="check"><input type="checkbox" name="organizations[]" value="{{ $slug }}" @checked(in_array((string) $slug, $chosenOrganizations, true))>{{ $label }}</label>
                @empty
                    <p class="muted">Aucune organisation pour l’instant.</p>
                @endforelse
                @if ($fieldError('organizations'))<p class="error-text" id="organizations-error">{{ $fieldError('organizations') }}</p>@endif
            </fieldset>
        </fieldset>

        <fieldset>
            <legend>Thèmes par défaut</legend>
            <p class="muted" style="margin: 0">Un article sans mot du dictionnaire reçoit le thème principal (ou celui de son flux). Le second présente aussi le média dans les choix des lecteurs. Changer les thèmes, le statut payant ou la région reclasse les articles du média.</p>
            @foreach (['Thème principal', 'Second thème'] as $index => $label)
                <div class="field">
                    <label for="themes-{{ $index }}">{{ $label }}</label>
                    <select id="themes-{{ $index }}" name="themes[]" @if ($fieldError('themes.'.$index) || ($index === 0 && $errors->first('themes'))) aria-invalid="true" aria-describedby="themes-error" @endif>
                        <option value="">Aucun</option>
                        @foreach ($themes as $slug => $themeLabel)<option value="{{ $slug }}" @selected(($chosenThemes[$index] ?? '') === $slug)>{{ $themeLabel }}</option>@endforeach
                    </select>
                </div>
            @endforeach
            @if ($fieldError('themes'))<p class="error-text" id="themes-error">{{ $fieldError('themes') }}</p>@endif
            <label class="check" for="single_subject"><input type="checkbox" id="single_subject" name="single_subject" value="1" @checked($value('single_subject', $media->single_subject))> Média sur un seul sujet : son thème principal est toujours gardé</label>
        </fieldset>

        <fieldset>
            <legend>Images</legend>
            <div class="field">
                <label for="logo_url">Logo (adresse d’une image JPEG, PNG, WebP ou GIF)</label>
                <small id="logo_url-hint">Copié, recadré et entouré d’une marge par l’instance dans les minutes qui suivent, puis affiché depuis l’instance : le site du média ne voit pas les visiteurs.</small>
                <input type="url" id="logo_url" name="logo_url" inputmode="url" value="{{ $value('logo_url', $media->logo_url) }}" aria-describedby="{{ $describedBy('logo_url') }}" @if ($fieldError('logo_url')) aria-invalid="true" @endif>
                @if ($fieldError('logo_url'))<p class="error-text" id="logo_url-error">{{ $fieldError('logo_url') }}</p>@endif
            </div>
            <div class="field">
                <label for="favicon_url">Favicon (adresse d’une image PNG, JPEG, WebP ou GIF, ou d’un ICO qui contient un PNG ; pas de SVG)</label>
                <small id="favicon_url-hint">De préférence l’icône « apple-touch-icon » du site (180 px). Copiée par l’instance.</small>
                <input type="url" id="favicon_url" name="favicon_url" inputmode="url" value="{{ $value('favicon_url', $media->favicon_url) }}" aria-describedby="{{ $describedBy('favicon_url') }}" @if ($fieldError('favicon_url')) aria-invalid="true" @endif>
                @if ($fieldError('favicon_url'))<p class="error-text" id="favicon_url-error">{{ $fieldError('favicon_url') }}</p>@endif
            </div>
        </fieldset>

        <fieldset>
            <legend>Réseaux sociaux</legend>
            <div class="field">
                <label for="mastodon_url">Compte Mastodon (adresse https)</label>
                <small id="mastodon_url-hint">Par exemple https://instance/@compte.</small>
                <input type="url" id="mastodon_url" name="mastodon_url" inputmode="url" value="{{ $value('mastodon_url', $media->mastodon_url) }}" aria-describedby="{{ $describedBy('mastodon_url') }}" @if ($fieldError('mastodon_url')) aria-invalid="true" @endif>
                @if ($fieldError('mastodon_url'))<p class="error-text" id="mastodon_url-error">{{ $fieldError('mastodon_url') }}</p>@endif
            </div>
            <div class="field">
                <label for="social_links">Autres réseaux sociaux (une adresse https par ligne)</label>
                <small id="social_links-hint">Bluesky, YouTube, Instagram, Facebook, LinkedIn… : le réseau se reconnaît à l’adresse. Dix au plus.</small>
                <textarea id="social_links" name="social_links" rows="4" spellcheck="false" aria-describedby="{{ $describedBy('social_links') }}" @if ($fieldError('social_links')) aria-invalid="true" @endif>{{ $value('social_links', implode("\n", $media->social_links ?? [])) }}</textarea>
                @if ($fieldError('social_links'))<p class="error-text" id="social_links-error">{{ $fieldError('social_links') }}</p>@endif
            </div>
        </fieldset>

        <fieldset>
            <legend>Infolettre</legend>
            <label class="check" for="has_newsletter"><input type="checkbox" id="has_newsletter" name="has_newsletter" value="1" @checked($value('has_newsletter', $media->has_newsletter))> Le média a une infolettre</label>
            <div class="field">
                <label for="newsletter_url">Inscription à son infolettre (adresse)</label>
                <small id="newsletter_url-hint">Une adresse coche aussi la case ci-dessus.</small>
                <input type="url" id="newsletter_url" name="newsletter_url" inputmode="url" value="{{ $value('newsletter_url', $media->newsletter_url) }}" aria-describedby="{{ $describedBy('newsletter_url') }}" @if ($fieldError('newsletter_url')) aria-invalid="true" @endif>
                @if ($fieldError('newsletter_url'))<p class="error-text" id="newsletter_url-error">{{ $fieldError('newsletter_url') }}</p>@endif
            </div>
        </fieldset>

        <fieldset>
            <legend>Soutien et accès</legend>
            <div class="field">
                <label for="paywall_status">Statut payant</label>
                <small id="paywall_status-hint">Payant : ses articles sont marqués payants. Gratuit : aucun ne l’est. Mixte : selon les marqueurs de chaque article dans le flux.</small>
                <select id="paywall_status" name="paywall_status" aria-describedby="{{ $describedBy('paywall_status') }}" @if ($fieldError('paywall_status')) aria-invalid="true" @endif>
                    @foreach ($paywallOptions as $option => $label)<option value="{{ $option }}" @selected((string) $value('paywall_status', $media->paywall_status?->value) === (string) $option)>{{ $label }}</option>@endforeach
                </select>
                @if ($fieldError('paywall_status'))<p class="error-text" id="paywall_status-error">{{ $fieldError('paywall_status') }}</p>@endif
            </div>
            <div class="field">
                <label for="donation_url">Page de don (adresse)</label>
                <input type="url" id="donation_url" name="donation_url" inputmode="url" value="{{ $value('donation_url', $media->donation_url) }}" @if ($fieldError('donation_url')) aria-invalid="true" aria-describedby="donation_url-error" @endif>
                @if ($fieldError('donation_url'))<p class="error-text" id="donation_url-error">{{ $fieldError('donation_url') }}</p>@endif
            </div>
            <div class="field">
                <label for="subscription_url">Page d’abonnement payant, numérique ou papier (adresse)</label>
                <input type="url" id="subscription_url" name="subscription_url" inputmode="url" value="{{ $value('subscription_url', $media->subscription_url) }}" @if ($fieldError('subscription_url')) aria-invalid="true" aria-describedby="subscription_url-error" @endif>
                @if ($fieldError('subscription_url'))<p class="error-text" id="subscription_url-error">{{ $fieldError('subscription_url') }}</p>@endif
            </div>
        </fieldset>

        <div class="actions">
            <button type="submit">Enregistrer la fiche</button>
            <a href="{{ route('admin.follow-up', ['statut' => 'tous']) }}#media-{{ $media->id }}">Annuler</a>
        </div>
    </form>
@endsection
