@extends('public.layout')

@section('title', 'Recevoir '.config('lacrue.instance_name'))
@section('description', 'Les médias indépendants dans une seule infolettre : choisissez vos thèmes et votre rythme.')
@section('canonical', rtrim((string) config('app.url'), '/').'/')
@section('sans-inscription', '1')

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
        'email' => $error('email'),
        'frequency' => $error('frequency'),
        'time_1' => $error('time_1'),
        'time_2' => $error('time_2'),
        'weekly_day' => $error('weekly_day'),
        'timezone' => $error('timezone'),
        'themes' => $error('themes', 'themes.*'),
        'regions' => $error('regions', 'regions.*'),
        'form' => $error('form'),
    ];
    $labels = ['email' => 'Adresse email', 'frequency' => 'Rythme', 'time_1' => 'Heure d’envoi', 'time_2' => 'Seconde heure', 'weekly_day' => 'Jour d’envoi', 'timezone' => 'Fuseau horaire', 'themes' => 'Thèmes', 'regions' => 'Régions', 'form' => 'Formulaire'];
    $anchors = ['frequency' => 'freq-daily', 'themes' => 'theme-'.array_key_first($themes), 'regions' => 'regions', 'form' => 'submit'];
    $described = static fn (string $key, ?string $hint = null): string => trim(($fieldErrors[$key] !== null ? $key.'-error ' : '').($hint ?? ''));
    $frequencies = ['daily' => 'Une fois par jour', 'twice_daily' => 'Deux fois par jour', 'weekly' => 'Une fois par semaine'];
    // Heures d'exemple de l'aide : celles proposées par défaut (lacrue.signup.default_times).
    $exampleTimes = array_map(static fn (string $t): string => $hours[$t] ?? $t, (array) config('lacrue.signup.default_times'));
    $pendingDays = (int) config('lacrue.signup.pending_days');
@endphp

@include('public.partials.form-parts')

@push('styles')
<style>
    .accueil-sous-titre { font-size: 24px; line-height: 1.3; margin: 0; max-width: var(--colonne-texte); }
    @media (max-width: 599px) { .accueil-sous-titre { font-size: 20px; } }
</style>
@endpush

@section('content')
    <div class="lc-tete-page">
        <h1>Faisons monter le niveau de l’info</h1>
        <p class="sous-titre accueil-sous-titre">Une infolettre pour découvrir {{ $media->count() }} médias indépendants et engagés</p>
        <p class="chapo">Il existe des médias qui n’ont de comptes à rendre qu’à leurs lecteurs. Vous ne les connaissez peut-être pas encore : {{ config('lacrue.instance_name') }} vous les apporte dans votre boîte mail, sur vos thèmes et à votre rythme. La suite se lit à la source.</p>
    </div>

    <div class="lc-deux-colonnes lc-section">
        <div class="lc-pile lc-pile--large">
            @include('public.partials.error-summary', ['fieldErrors' => $fieldErrors, 'labels' => $labels, 'anchors' => $anchors])

            <form method="post" action="{{ route('signup.store') }}" class="lc-pile lc-pile--large" novalidate data-settings>
                <input type="hidden" name="form_token" value="{{ $formToken }}">
                {{-- Champ piège (T19) : invisible et hors du parcours au clavier ; seul un robot le remplit. --}}
                <div class="lc-piege" aria-hidden="true">
                    <label for="website">Ne pas remplir ce champ</label>
                    <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
                </div>

                <div class="lc-groupe">
                    <label for="email" class="lc-label">Votre adresse email</label>
                    <input class="lc-champ" id="email" name="email" type="email" autocomplete="email" spellcheck="false" required maxlength="254" value="{{ $values['email'] }}" placeholder="vous@exemple.fr" @if ($fieldErrors['email']) aria-invalid="true" aria-describedby="email-error" @endif>
                    @include('public.partials.field-error', ['id' => 'email-error', 'message' => $fieldErrors['email']])
                </div>

                <fieldset class="lc-groupe" @if ($described('frequency', 'freq-hint') !== '') aria-describedby="{{ $described('frequency', 'freq-hint') }}" @endif>
                    <legend class="lc-label">À quel rythme ?</legend>
                    @include('public.partials.field-error', ['id' => 'frequency-error', 'message' => $fieldErrors['frequency']])
                    <div class="lc-grille-2">
                        @foreach ($frequencies as $value => $label)
                            <label class="lc-carte"><input class="lc-coche" type="radio" name="frequency" id="freq-{{ str_replace('_', '-', $value) }}" value="{{ $value }}" {{ $values['frequency'] === $value ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                    <p class="lc-aide" id="freq-hint">Une fois par jour : l’heure. Deux fois par jour : les deux heures, par exemple {{ implode(' et ', $exampleTimes) }}. Une fois par semaine : le jour et l’heure.</p>
                    <div class="lc-champs-ligne">
                        <div class="lc-groupe" data-for="weekly">
                            <label for="weekly_day" class="lc-label">Jour d’envoi <small>(une fois par semaine)</small></label>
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
                            <label for="time_2" class="lc-label">Seconde heure <small>(deux fois par jour)</small></label>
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
                    </div>
                    @include('public.partials.timezone-field', ['otherTimezones' => [], 'timezoneError' => $fieldErrors['timezone']])
                </fieldset>

                <fieldset class="lc-groupe" @if ($fieldErrors['themes']) aria-describedby="themes-error" @endif>
                    <legend class="lc-label">Quels thèmes ? <small>(au moins un)</small></legend>
                    @include('public.partials.field-error', ['id' => 'themes-error', 'message' => $fieldErrors['themes']])
                    <div class="lc-grille-2">
                        @foreach ($themes as $slug => $label)
                            <label class="lc-carte"><input class="lc-coche" type="checkbox" name="themes[]" id="theme-{{ $slug }}" value="{{ $slug }}" {{ in_array($slug, $values['themes'], true) ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="lc-groupe" id="regions" @if ($described('regions', 'regions-hint') !== '') aria-describedby="{{ $described('regions', 'regions-hint') }}" @endif>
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
                    <label class="lc-option"><input class="lc-coche" type="checkbox" id="other_local_media" name="other_local_media" value="1" {{ $values['other_local_media'] ? 'checked' : '' }} aria-describedby="other-local-hint"><span><strong>Aussi les médias locaux d’autres régions</strong><span id="other-local-hint">Sans cette case, un média local n’apparaît dans vos lettres que si vous avez choisi sa région.</span></span></label>
                </fieldset>

                <label class="lc-option"><input class="lc-coche" type="checkbox" id="exclude_paywalled" name="exclude_paywalled" value="1" {{ $values['exclude_paywalled'] ? 'checked' : '' }} aria-describedby="paywall-hint"><span><strong>Pas d’articles réservés aux abonnés</strong><span id="paywall-hint">Nous retirons de vos lettres les articles que le média signale comme réservés à ses abonnés. Sans cette case, ils y restent, avec la mention “Réservé aux abonnés”.</span></span></label>

                @include('public.partials.clicks-consent', ['checked' => $values['clicks_consent']])

                <div class="lc-pile">
                    <div><button class="lc-bouton lc-bouton--primaire" type="submit" id="submit">Recevoir ma première lettre</button></div>
                    @include('public.partials.field-error', ['id' => 'form-error', 'message' => $fieldErrors['form']])
                    <p class="lc-aide">Votre première lettre part tout de suite, composée selon vos choix : jugez sur pièce. Pour la suite, confirmez d’un clic dans cette lettre ; sans confirmation, nous effaçons votre adresse au bout de {{ $pendingDays }} jours. Elle ne sert qu’à cet envoi et n’est jamais transmise aux médias. <a class="lc-lien" href="{{ route('privacy') }}">Vos données et la vie privée</a></p>
                </div>
            </form>
        </div>

        <aside class="lc-pile lc-pile--large" aria-label="Une passerelle, pas un média de plus">
            <div class="lc-encart">
                <h2>@include('public.partials.icon', ['name' => 'lettre'])Une passerelle, pas un média de plus</h2>
                <p>Le titre, quelques lignes, le nom du média. Pour lire la suite, vous allez sur le site du média : c’est lui qui fait le travail.</p>
            </div>
            <div>
                <div class="lc-argument">@include('public.partials.icon', ['name' => 'media'])<div><h3>{{ $media->count() }} médias qui ne doivent rien à personne</h3><p>Francophones, choisis selon des critères publics. <a class="lc-lien" href="{{ route('media.index') }}">Voir qui ils sont</a></p></div></div>
                <div class="lc-argument">@include('public.partials.icon', ['name' => 'regle'])<div><h3>Personne ne choisit pour vous. Pas même nous</h3><p>Un article par média et par rubrique, tiré au sort, les plus récents ayant plus de chances. La même règle pour tous, et elle est publique.</p></div></div>
                <div class="lc-argument">@include('public.partials.icon', ['name' => 'prive'])<div><h3>Votre attention n’est pas à vendre</h3><p>Ni publicité, ni pistage, ni revente de votre adresse.</p></div></div>
                <div class="lc-argument"><span aria-hidden="true"></span><div><h3>Un logiciel libre</h3><p>Porté par l’équipe de Badsender. Bientôt, d’autres pourront monter leur propre sélection.</p></div></div>
            </div>
        </aside>
    </div>

    @include('public.partials.form-script')
@endsection
