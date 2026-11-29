@extends('public.layout')

@section('title', 'Vos réglages')

@push('head')
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@php
    $error = static function (string ...$keys) use ($errors): ?string {
        foreach ($keys as $key) {
            if ($errors->has($key)) {
                return $errors->first($key);
            }
        }

        return null;
    };
    $fieldErrors = [
        'frequency' => $error('frequency'), 'time_1' => $error('time_1'), 'time_2' => $error('time_2'), 'weekly_day' => $error('weekly_day'),
        'timezone' => $error('timezone'), 'max_items' => $error('max_items'), 'themes' => $error('themes', 'themes.*'), 'regions' => $error('regions', 'regions.*'),
        'countries' => $error('countries', 'countries.*'), 'formats' => $error('formats', 'formats.*'), 'media' => $error('media', 'media.*'),
        'duration' => $error('duration'),
    ];
    $labels = ['frequency' => 'Rythme', 'time_1' => 'Heure d’envoi', 'time_2' => 'Seconde heure', 'weekly_day' => 'Jour d’envoi', 'timezone' => 'Fuseau horaire', 'max_items' => 'Articles par lettre', 'themes' => 'Thèmes', 'regions' => 'Régions', 'countries' => 'Territoires', 'formats' => 'Formats', 'media' => 'Médias', 'duration' => 'Durée de la pause'];
    $anchors = ['frequency' => 'freq-daily', 'themes' => 'theme-'.array_key_first($themes), 'regions' => 'regions', 'countries' => 'territoires', 'formats' => 'formats', 'media' => 'media-list', 'duration' => 'pause'];
    $described = static fn (string $key, ?string $hint = null): string => trim(($fieldErrors[$key] !== null ? $key.'-error ' : '').($hint ?? ''));
    $frequencies = ['daily' => 'Une fois par jour', 'twice_daily' => 'Deux fois par jour', 'weekly' => 'Une fois par semaine'];
    // Même ordre ici et sur la page d'un média : du plus au moins.
    $mediaModes = ['priority' => 'Prioritaire', 'included' => 'Normal', 'excluded' => 'Ne plus recevoir'];
    $priorityCap = app(\App\Domain\Selection\DiversityPicker::class)->priorityCap();
    $base = route('preferences.show', ['key' => $key]);
@endphp

@include('public.partials.form-parts')
@push('styles')
<style>
    .lc-reglage-media { border: 0; margin: 0; padding: var(--espace-2) 0; min-width: 0; box-shadow: inset 0 1px 0 var(--filet); }
    .lc-reglage-media > legend { float: left; width: 100%; padding: 0; margin: 0 0 4px; font-family: var(--font-titre); font-size: 17px; font-weight: 700; }
    .lc-reglage-media > legend + div { clear: both; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--espace-1) var(--espace-2); align-items: center; }
    .lc-reglage-media p { margin: 0; font-size: 15px; line-height: 1.5; }
    .lc-reglage-media .lc-aide { font-size: 14px; }
    .lc-segments { display: flex; flex-wrap: wrap; box-shadow: inset 0 0 0 2px var(--encre); max-width: 100%; }
    .lc-segments label { display: flex; align-items: center; gap: 8px; min-height: var(--zone-clic); padding: 0 12px; font-size: 15px; cursor: pointer; }
    .lc-segments label + label { box-shadow: inset 1px 0 0 var(--encre); }
    .lc-segments label:has(.lc-coche:checked) { background: var(--fond-choisi); font-weight: 600; }
    .lc-segments label:has(.lc-coche:focus-visible) { outline: var(--focus-epaisseur) solid var(--focus); outline-offset: var(--focus-decalage); }
    .lc-segments .lc-coche { width: 18px; height: 18px; }
    @media (max-width: 599px) { .lc-reglage-media > legend + div { grid-template-columns: minmax(0, 1fr); } }
</style>
@endpush

@section('content')
    <div class="lc-tete-page">
        <h1>Vos réglages</h1>
        <p class="lc-aide">Lien personnel de {{ $maskedEmail }}. Gardez-le pour vous : il donne accès à vos réglages sans mot de passe.</p>
        @if (! $pending)
            @if ($reconfirmationEraseOn)
                <p><strong>Vos lettres sont en pause</strong> : vous n’avez pas répondu à la question “Vous lisez toujours ?”. Sans nouvelle de vous, nous effaçons votre adresse et vos réglages le {{ $reconfirmationEraseOn }}. <a class="lc-lien lc-lien--action" href="#pause">Reprendre mes lettres</a></p>
            @elseif ($pausedUntil)
                <p><strong>Vos lettres sont en pause jusqu’au {{ $pausedUntil }}.</strong> Elles reprennent d’elles-mêmes ensuite.</p>
            @elseif ($nextSend)
                <p>Prochaine lettre : {{ $nextSend }} ({{ $zoneLabel }}). Vos changements s’y appliquent.</p>
            @endif
        @endif
    </div>

    <div class="lc-deux-colonnes lc-section">
        <div class="lc-pile lc-pile--large">
            @if ($notice)
                <div class="lc-message lc-message--succes" role="status">
                    @include('public.partials.icon', ['name' => 'valider'])
                    <div><p class="lc-message-titre">{{ $notice[0] }}</p><p>{{ $notice[1] }}</p></div>
                </div>
            @endif

            @if ($pending)
                <div class="lc-message lc-message--info">
                    @include('public.partials.icon', ['name' => 'info'])
                    <div class="lc-pile">
                        <div>
                            <h2 class="lc-message-titre">Votre inscription n’est pas encore confirmée</h2>
                            <p>Vous ne recevez pas d’autre lettre avant de confirmer. Sans confirmation, nous effaçons votre adresse {{ (int) config('lacrue.signup.pending_days') }} jours après l’inscription.</p>
                        </div>
                        <form method="post" action="{{ $base }}/confirmer">
                            <button type="submit" class="lc-bouton lc-bouton--primaire">Confirmer mon inscription</button>
                        </form>
                    </div>
                </div>
            @endif

            @include('public.partials.error-summary', ['fieldErrors' => $fieldErrors, 'labels' => $labels, 'anchors' => $anchors])

            <form method="post" action="{{ $base }}" class="lc-pile lc-pile--large" novalidate data-settings>
                <fieldset class="lc-groupe" id="rythme" aria-describedby="{{ $described('frequency', 'freq-hint') }}">
                    <legend class="lc-label">À quel rythme ?</legend>
                    @include('public.partials.field-error', ['id' => 'frequency-error', 'message' => $fieldErrors['frequency']])
                    <div class="lc-grille-2">
                        @foreach ($frequencies as $value => $label)
                            <label class="lc-carte"><input class="lc-coche" type="radio" name="frequency" id="freq-{{ str_replace('_', '-', $value) }}" value="{{ $value }}" {{ $values['frequency'] === $value ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                    <p class="lc-aide" id="freq-hint">Deux fois par jour : choisissez les deux heures. Une fois par semaine : le jour et l’heure.</p>
                    <div class="lc-champs-ligne">
                        <div class="lc-groupe" data-for="weekly">
                            <label for="weekly_day" class="lc-label">Jour d’envoi</label>
                            <span class="lc-select">
                                <select class="lc-champ" id="weekly_day" name="weekly_day" @if ($fieldErrors['weekly_day']) aria-invalid="true" aria-describedby="weekly_day-error" @endif>
                                    @foreach ($days as $number => $day)
                                        <option value="{{ $number }}" {{ (string) $values['weekly_day'] === (string) $number ? 'selected' : '' }}>{{ $day }}</option>
                                    @endforeach
                                </select>
                                @include('public.partials.icon', ['name' => 'chevron', 'small' => true])
                            </span>
                            @include('public.partials.field-error', ['id' => 'weekly_day-error', 'message' => $fieldErrors['weekly_day']])
                        </div>
                        <div class="lc-groupe">
                            <label for="time_1" class="lc-label">Heure d’envoi <small>(heure du fuseau choisi ci-dessous)</small></label>
                            <span class="lc-select">
                                <select class="lc-champ" id="time_1" name="time_1" @if ($fieldErrors['time_1']) aria-invalid="true" aria-describedby="time_1-error" @endif>
                                    @foreach ($hours as $value => $label)
                                        <option value="{{ $value }}" {{ $values['time_1'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @include('public.partials.icon', ['name' => 'chevron', 'small' => true])
                            </span>
                            @include('public.partials.field-error', ['id' => 'time_1-error', 'message' => $fieldErrors['time_1']])
                        </div>
                        <div class="lc-groupe" data-for="twice_daily">
                            <label for="time_2" class="lc-label">Seconde heure</label>
                            <span class="lc-select">
                                <select class="lc-champ" id="time_2" name="time_2" @if ($fieldErrors['time_2']) aria-invalid="true" aria-describedby="time_2-error" @endif>
                                    @foreach ($hours as $value => $label)
                                        <option value="{{ $value }}" {{ $values['time_2'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @include('public.partials.icon', ['name' => 'chevron', 'small' => true])
                            </span>
                            @include('public.partials.field-error', ['id' => 'time_2-error', 'message' => $fieldErrors['time_2']])
                        </div>
                        <div class="lc-groupe">
                            <label for="max_items" class="lc-label">Articles par lettre, au plus</label>
                            <span class="lc-select">
                                <select class="lc-champ" id="max_items" name="max_items" @if ($fieldErrors['max_items']) aria-invalid="true" aria-describedby="max_items-error" @endif>
                                    @foreach ($volumes as $volume)
                                        <option value="{{ $volume }}" {{ (string) $values['max_items'] === (string) $volume ? 'selected' : '' }}>{{ $volume }}</option>
                                    @endforeach
                                </select>
                                @include('public.partials.icon', ['name' => 'chevron', 'small' => true])
                            </span>
                            @include('public.partials.field-error', ['id' => 'max_items-error', 'message' => $fieldErrors['max_items']])
                        </div>
                    </div>
                    @include('public.partials.timezone-field', ['timezoneError' => $fieldErrors['timezone']])
                </fieldset>

                <div class="lc-bloc">
                <fieldset class="lc-groupe" id="themes" @if ($fieldErrors['themes']) aria-describedby="themes-error" @endif>
                    <legend class="lc-label">Quels thèmes ? <small>(au moins un)</small></legend>
                    @include('public.partials.field-error', ['id' => 'themes-error', 'message' => $fieldErrors['themes']])
                    <div class="lc-grille-2">
                        @foreach ($themes as $slug => $label)
                            <label class="lc-carte"><input class="lc-coche" type="checkbox" name="themes[]" id="theme-{{ $slug }}" value="{{ $slug }}" {{ in_array($slug, $values['themes'], true) ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                </div>

                <div class="lc-bloc">
                <fieldset class="lc-groupe" id="territoires" aria-describedby="{{ $described('countries', 'countries-hint') }}">
                    <legend class="lc-label">Territoires <small>(facultatif)</small></legend>
                    <p class="lc-aide" id="countries-hint">Sans case cochée, vous recevez tous les territoires. Les médias internationaux sont toujours repris.</p>
                    @include('public.partials.field-error', ['id' => 'countries-error', 'message' => $fieldErrors['countries']])
                    <div class="lc-grille-2">
                        @foreach ($countries as $slug => $label)
                            <label class="lc-carte"><input class="lc-coche" type="checkbox" name="countries[]" value="{{ $slug }}" {{ in_array($slug, $values['countries'], true) ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                </div>

                <div class="lc-bloc">
                <fieldset class="lc-groupe" id="formats" aria-describedby="{{ $described('formats', 'formats-hint') }}">
                    <legend class="lc-label">Formats <small>(facultatif)</small></legend>
                    <p class="lc-aide" id="formats-hint">Sans case cochée, vous recevez tous les formats.</p>
                    @include('public.partials.field-error', ['id' => 'formats-error', 'message' => $fieldErrors['formats']])
                    <div class="lc-grille-2">
                        @foreach ($formats as $slug => $label)
                            <label class="lc-carte"><input class="lc-coche" type="checkbox" name="formats[]" value="{{ $slug }}" {{ in_array($slug, $values['formats'], true) ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                    <label class="lc-option"><input class="lc-coche" type="checkbox" id="investigations_only" name="investigations_only" value="1" {{ $values['investigations_only'] ? 'checked' : '' }}><span><strong>Seulement les enquêtes</strong></span></label>
                    <label class="lc-option"><input class="lc-coche" type="checkbox" id="exclude_paywalled" name="exclude_paywalled" value="1" {{ $values['exclude_paywalled'] ? 'checked' : '' }} aria-describedby="paywall-hint"><span><strong>Pas d’articles réservés aux abonnés</strong><span id="paywall-hint">Nous retirons de vos lettres les articles que le média signale comme réservés à ses abonnés. Sans cette case, ils y restent, avec la mention “Réservé aux abonnés”.</span></span></label>
                </fieldset>
                </div>

                <div class="lc-bloc">
                <fieldset class="lc-groupe" id="regions" aria-describedby="{{ $described('regions', 'regions-hint') }}">
                    <legend class="lc-label">Actualité locale <small>(facultatif)</small></legend>
                    <p class="lc-aide" id="regions-hint">Chaque région choisie ajoute une rubrique locale à votre lettre.</p>
                    @include('public.partials.field-error', ['id' => 'regions-error', 'message' => $fieldErrors['regions']])
                    <details class="lc-depliant" @if ($values['regions'] !== []) open @endif>
                        <summary class="lc-lien lc-lien--action">{{ $values['regions'] === [] ? 'Choisir des régions' : 'Régions choisies : '.implode(', ', array_map(fn ($r) => $regions[$r] ?? $r, $values['regions'])) }}@include('public.partials.icon', ['name' => 'chevron', 'small' => true])</summary>
                        <div class="lc-grille-2">
                            @foreach ($regions as $slug => $label)
                                <label class="lc-carte"><input class="lc-coche" type="checkbox" name="regions[]" value="{{ $slug }}" {{ in_array($slug, $values['regions'], true) ? 'checked' : '' }}>{{ $label }}</label>
                            @endforeach
                        </div>
                    </details>
                    <label class="lc-option"><input class="lc-coche" type="checkbox" id="other_local_media" name="other_local_media" value="1" {{ $values['other_local_media'] ? 'checked' : '' }} aria-describedby="other-local-hint"><span><strong>Aussi les médias locaux d’autres régions</strong><span id="other-local-hint">Sans cette case, un média local n’apparaît dans vos lettres que si vous avez choisi sa région ou si vous le suivez en priorité.</span></span></label>
                </fieldset>
                </div>

                <section class="lc-bloc lc-pile" aria-labelledby="media-title">
                    <h2 id="media-title">Vos médias</h2>
                    <div class="lc-pile texte-petit">
                        <p class="lc-aide">Chaque média entre dans le tirage au sort, à raison d’un article par rubrique. Pour chacun, trois choix :</p>
                        <ul class="lc-liste lc-liste--puces lc-aide">
                            <li><span>“Prioritaire” : choisi avant les autres dans vos thèmes, jusqu’à {{ $priorityCap }} articles par rubrique.</span></li>
                            <li><span>“Normal” : il entre dans le tirage au sort.</span></li>
                            <li><span>“Ne plus recevoir” : plus rien de lui, par exemple si vous recevez déjà son infolettre.</span></li>
                        </ul>
                        <p class="lc-aide">Même avec beaucoup de médias prioritaires, une part de chaque lettre reste tirée au sort.</p>
                    </div>
                    @include('public.partials.field-error', ['id' => 'media-error', 'message' => $fieldErrors['media']])
                    <div id="media-list">
                        <div class="lc-pile" style="margin-bottom:var(--espace-2)">
                            <p class="lc-compteur" id="media-count" role="status" aria-live="polite">{{ $media->count() }} médias repris</p>
                            <div class="lc-groupe" hidden data-js>
                                <label for="media-filter" class="lc-label">Chercher un média</label>
                                <input class="lc-champ" type="search" id="media-filter">
                            </div>
                        </div>
                        @foreach ($media as $item)
                            @php
                                $choice = $values['media'][$item->id] ?? 'included';
                                $newsletter = $item->newsletter_url ?? ($item->has_newsletter ? $item->website_url : null);
                            @endphp
                            <fieldset class="lc-reglage-media" data-media data-name="{{ mb_strtolower($item->name) }}" data-themes="{{ implode(' ', $mediaThemes[$item->id] ?? []) }}" data-region="{{ $item->region }}">
                                <legend>{{ $item->name }}</legend>
                                <div>
                                    <div>
                                        <p class="lc-aide">{{ $item->themes->map(fn ($t) => $themes[$t->theme] ?? null)->filter()->implode(', ') }}{{ $item->region ? ' · '.($regions[$item->region] ?? $item->region) : '' }}</p>
                                        @if ($newsletter)
                                            <p><a class="lc-lien" href="{{ $newsletter }}" rel="noopener noreferrer">S’abonner à son infolettre</a></p>
                                        @elseif ($item->feeds->first())
                                            <p>Pas d’infolettre : <a class="lc-lien" href="{{ $item->feeds->first()->url }}" rel="noopener noreferrer">suivre son flux RSS</a></p>
                                        @endif
                                    </div>
                                    <div class="lc-segments">
                                        @foreach ($mediaModes as $mode => $modeLabel)
                                            <label><input class="lc-coche" type="radio" name="media[{{ $item->id }}]" value="{{ $mode }}" {{ $choice === $mode ? 'checked' : '' }}>{{ $modeLabel }}</label>
                                        @endforeach
                                    </div>
                                </div>
                            </fieldset>
                        @endforeach
                        <button type="button" class="lc-bouton lc-bouton--secondaire" id="media-all" hidden data-js>Afficher tous les médias</button>
                    </div>

                    @foreach ($priorityMedia as $item)
                        @php($newsletter = $item->newsletter_url ?? ($item->has_newsletter ? $item->website_url : null))
                        @if ($newsletter)
                            <div class="lc-message lc-message--info">
                                @include('public.partials.icon', ['name' => 'lettre'])
                                <div class="lc-pile">
                                    <div>
                                        <p class="lc-message-titre">Vous suivez {{ $item->name }} en priorité</p>
                                        <p>Pour ne rien rater de ce média, abonnez-vous à son infolettre, sur son site.</p>
                                    </div>
                                    <div><a class="lc-bouton lc-bouton--secondaire" href="{{ $newsletter }}" rel="noopener noreferrer">S’abonner à son infolettre</a></div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </section>

                <div class="lc-bloc">
                    @include('public.partials.clicks-consent', ['checked' => $values['clicks_consent']])
                </div>

                <div>
                    <button type="submit" class="lc-bouton {{ $pending ? 'lc-bouton--secondaire' : 'lc-bouton--primaire' }}">Enregistrer mes réglages</button>
                </div>
            </form>

            <section class="lc-bloc lc-pile" id="pause" aria-labelledby="pause-title">
                <h2 id="pause-title">Faire une pause</h2>
                @if ($reconfirmationEraseOn)
                    <p>Vos lettres sont en pause : vous n’avez pas répondu à la question “Vous lisez toujours ?”.</p>
                    <form method="post" action="{{ $base }}/reprendre">
                        <button type="submit" class="lc-bouton lc-bouton--secondaire">Reprendre mes lettres</button>
                    </form>
                @elseif ($pausedUntil)
                    <p>Vos lettres sont en pause jusqu’au {{ $pausedUntil }}.</p>
                    <form method="post" action="{{ $base }}/reprendre">
                        <button type="submit" class="lc-bouton lc-bouton--secondaire">Reprendre mes lettres maintenant</button>
                    </form>
                @else
                    <p class="lc-aide">Nous gardons vos réglages. Vos lettres reprennent d’elles-mêmes à la fin de la pause.</p>
                    <form method="post" action="{{ $base }}/pause" class="lc-pile">
                        <fieldset class="lc-groupe" @if ($fieldErrors['duration']) aria-describedby="duration-error" @endif>
                            <legend class="lc-label">Durée de la pause</legend>
                            @include('public.partials.field-error', ['id' => 'duration-error', 'message' => $fieldErrors['duration']])
                            <div class="lc-champs-ligne">
                                @foreach ($pauses as $value => $label)
                                    <label class="lc-carte"><input class="lc-coche" type="radio" name="duration" value="{{ $value }}" {{ $loop->first ? 'checked' : '' }}>{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div><button type="submit" class="lc-bouton lc-bouton--secondaire">Mettre en pause</button></div>
                    </form>
                @endif
            </section>

            <section class="lc-bloc lc-pile" id="desinscription" aria-label="Me désinscrire">
                <form method="post" action="{{ $base }}/desinscription">
                    <button type="submit" class="lc-bouton lc-bouton--secondaire">Me désinscrire</button>
                </form>
                <p class="lc-aide">Plus aucune lettre. Nous effaçons votre adresse, vos réglages et vos choix de médias.</p>
            </section>
        </div>

        <aside class="lc-pile lc-pile--large" aria-label="Sur cette page">
            <nav aria-labelledby="sommaire-titre">
                <p class="lc-libelle" id="sommaire-titre" style="color:var(--encre);margin-bottom:8px">Sur cette page</p>
                <ol class="lc-sommaire">
                    <li><a class="lc-lien" href="#rythme">Rythme et heure d’envoi</a></li>
                    <li><a class="lc-lien" href="#themes">Thèmes</a></li>
                    <li><a class="lc-lien" href="#territoires">Territoires et formats</a></li>
                    <li><a class="lc-lien" href="#regions">Actualité locale</a></li>
                    <li><a class="lc-lien" href="#media-title">Vos médias</a></li>
                    <li><a class="lc-lien" href="#pause">Faire une pause</a></li>
                    <li><a class="lc-lien" href="#desinscription">Me désinscrire</a></li>
                </ol>
            </nav>
        </aside>
    </div>

    @include('public.partials.form-script')
@endsection
