<?php

declare(strict_types=1);

namespace App\Http\Forms;

use App\Domain\Media\Subdivisions;
use App\Domain\Subscriptions\DisposableDomains;
use App\Domain\Subscriptions\MailDomainChecker;
use App\Domain\Subscriptions\Timezones;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Enums\Frequency;
use App\Models\Article;
use App\Models\Feed;
use App\Models\Media;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Réglages communs au formulaire d'inscription (T18) et au centre de préférences (T21) :
 * mêmes valeurs proposées, mêmes règles, mêmes messages. Pays et actualité locale sont proposés sur
 * les deux pages, tous les pays au même niveau (ADR 048). Le centre de préférences ajoute les
 * formats, le volume et le suivi prioritaire d'un média.
 */
final class SubscriptionForm
{
    public const DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    public const FORMATS = ['article' => 'Articles', 'video' => 'Vidéos', 'podcast' => 'Podcasts et radio', 'magazine' => 'Revues'];

    /** Choix proposés pour chaque média dans le centre de préférences (l'inscription n'en propose plus). */
    public const PREFERENCES_MEDIA_CHOICES = ['included', 'priority', 'excluded'];

    /** @var Collection<int, Media>|null */
    private ?Collection $media = null;

    /**
     * Formats proposés au lecteur : « Revues » seulement quand un flux actif en donne ou qu'un article
     * de ce format est arrivé ces 90 derniers jours. Cocher un format qu'aucun média ne publie
     * donnerait une lettre vide.
     *
     * @return array<string, string>
     */
    private function offeredFormats(): array
    {
        $magazine = ContentFormat::Magazine->value;
        $published = Feed::query()->where('is_active', true)->where('default_format', $magazine)->exists()
            || Article::query()->where('format', $magazine)->where('first_seen_at', '>=', now()->subDays(90))->exists();

        return $published ? self::FORMATS : array_diff_key(self::FORMATS, [$magazine => true]);
    }

    /** @return array<string, mixed> valeurs communes aux deux vues */
    public function options(): array
    {
        $hours = (array) config('lacrue.signup.hours');
        $media = $this->media();

        return [
            'themes' => (array) config('lacrue.themes'),
            'regions' => (array) config('lacrue.regions'),
            'departments' => $this->departments(),
            'localAreas' => $this->localAreas(),
            'zoneLabels' => array_map(static fn (array $z): string => $z['label'], app(Subdivisions::class)->all()),
            'countries' => array_map(static fn (array $c): string => (string) $c['label'], (array) config('lacrue.countries')),
            'countryCounts' => $this->countryCounts($media),
            'formats' => $this->offeredFormats(),
            'volumes' => (array) config('lacrue.volumes'),
            'hours' => array_combine($hours, array_map(self::hourLabel(...), $hours)),
            'days' => self::DAYS,
            'timezones' => Timezones::proposed(),
            'otherTimezones' => Timezones::others(),
            'media' => $media,
            'mediaThemes' => $this->mediaThemes($media),
        ];
    }

    /** @return array<string, mixed> */
    public function normalize(Request $request, bool $preferences = false): array
    {
        $list = static fn (mixed $v): array => is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
        $media = $request->input('media');

        $input = [
            'frequency' => Text::of($request, 'frequency'),
            'time_1' => Text::of($request, 'time_1'),
            'time_2' => Text::of($request, 'time_2'),
            'weekly_day' => Text::of($request, 'weekly_day'),
            // Vide : « selon mes territoires » (Timezones::deduce), jamais l'adresse IP ni le navigateur.
            'timezone' => Text::of($request, 'timezone'),
            'themes' => $list($request->input('themes')),
            'regions' => $list($request->input('regions')),
            'subdivisions' => $list($request->input('subdivisions')),
            'exclude_paywalled' => $request->boolean('exclude_paywalled'),
            'other_local_media' => $request->boolean('other_local_media'),
            'media' => is_array($media) ? array_filter($media, 'is_string') : [],
            'countries' => $list($request->input('countries')),
        ];

        if ($preferences) {
            return $input + [
                'formats' => $list($request->input('formats')),
                'investigations_only' => $request->boolean('investigations_only'),
                'max_items' => Text::of($request, 'max_items'),
                'clicks_consent' => $request->boolean('clicks_consent'),
            ];
        }

        return $input + [
            'email' => mb_strtolower(trim(Text::of($request, 'email'))),
            'clicks_consent' => $request->boolean('clicks_consent'),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(bool $preferences = false): array
    {
        $hours = (array) config('lacrue.signup.hours');
        $choices = self::PREFERENCES_MEDIA_CHOICES;
        $known = $this->media()->pluck('id')->map(static fn ($id): string => (string) $id)->all();

        $rules = [
            'frequency' => ['required', Rule::enum(Frequency::class)],
            'time_1' => ['required', Rule::in($hours)],
            'time_2' => ['exclude_unless:frequency,'.Frequency::TwiceDaily->value, 'required', Rule::in($hours), 'different:time_1'],
            'weekly_day' => ['exclude_unless:frequency,'.Frequency::Weekly->value, 'required', 'integer', 'between:1,7'],
            // Liste blanche : un fuseau proposé ou un identifiant IANA exact, jamais une chaîne libre.
            'timezone' => ['nullable', 'string', 'max:64', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! Timezones::isAllowed($value)) {
                    $fail('Choisissez un fuseau horaire dans la liste.');
                }
            }],
            'themes' => ['required', 'array', 'min:1'],
            'themes.*' => ['distinct', Rule::in(array_keys((array) config('lacrue.themes')))],
            'regions' => ['array'],
            'regions.*' => ['distinct', Rule::in(array_keys((array) config('lacrue.regions')))],
            'subdivisions' => ['array'],
            'subdivisions.*' => ['distinct', Rule::in([...array_keys(array_merge([], ...array_values($this->departments()))), ...$this->zoneCodes()])],
            'countries' => ['array'],
            'countries.*' => ['distinct', Rule::in(array_keys((array) config('lacrue.countries')))],
        ];

        if ($preferences) {
            return $rules + [
                'media' => ['array', static function (string $attribute, mixed $value, Closure $fail) use ($known, $choices): void {
                    foreach ((array) $value as $id => $choice) {
                        if (! in_array((string) $id, $known, true) || ! in_array($choice, $choices, true)) {
                            $fail('Un choix de média n’est pas reconnu : rechargez la page, puis refaites vos choix.');

                            return;
                        }
                    }
                }],
                'formats' => ['array'],
                'formats.*' => ['distinct', Rule::in(array_keys(self::FORMATS))],
                'max_items' => ['required', Rule::in(array_map('strval', (array) config('lacrue.volumes')))],
            ];
        }

        return $rules + [
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc', static function (string $attribute, mixed $value, Closure $fail): void {
                $email = (string) $value;
                if (app(DisposableDomains::class)->isDisposable($email)) {
                    $fail('Cette adresse est une adresse jetable : indiquez une adresse que vous gardez, pour que la lettre vous parvienne dans la durée.');

                    return;
                }
                if (config('lacrue.signup.check_mx') && ! app(MailDomainChecker::class)->acceptsMail(substr($email, (int) strrpos($email, '@') + 1))) {
                    $fail('Le domaine de cette adresse, après le @, ne reçoit pas d’email : vérifiez qu’il est bien écrit.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required' => 'Indiquez votre adresse email.',
            'email.email' => 'Cette adresse ne semble pas complète : vérifiez qu’elle contient un @ et un nom de domaine.',
            'email.max' => 'Cette adresse est trop longue : :max caractères au plus. Vérifiez qu’elle est bien saisie.',
            'frequency.*' => 'Choisissez un rythme.',
            'time_1.*' => 'Choisissez une heure dans la liste.',
            'time_2.*' => 'Choisissez une seconde heure, différente de la première.',
            'weekly_day.*' => 'Choisissez le jour d’envoi.',
            'timezone.*' => 'Choisissez un fuseau horaire dans la liste.',
            'themes.required' => 'Choisissez au moins un thème.',
            'themes.min' => 'Choisissez au moins un thème.',
            'themes.*' => 'Choisissez des thèmes dans la liste.',
            'regions.*' => 'Choisissez des régions dans la liste.',
            'subdivisions.*' => 'Choisissez des zones dans la liste.',
            'countries.*' => 'Choisissez des pays dans la liste.',
            'formats.*' => 'Choisissez des formats dans la liste.',
            'max_items.*' => 'Choisissez un nombre d’articles dans la liste.',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string> heures triées
     */
    public function sendTimes(array $input): array
    {
        $times = [(string) $input['time_1']];
        if ($input['frequency'] === Frequency::TwiceDaily->value) {
            $times[] = (string) $input['time_2'];
        }
        sort($times);

        return $times;
    }

    /**
     * Fuseau retenu (T41) : celui choisi dans la liste, ou, laissé sur « selon mes territoires »,
     * celui de la région d'outre-mer ou du pays cochés (Timezones::deduce).
     *
     * @param  array<string, mixed>  $input  déjà validé
     */
    public function timezone(array $input): string
    {
        $chosen = (string) ($input['timezone'] ?? '');
        if ($chosen !== '' && Timezones::isAllowed($chosen)) {
            return $chosen;
        }

        return Timezones::deduce(array_values(array_filter((array) ($input['countries'] ?? []), 'is_string')), $this->regions($input));
    }

    /**
     * Valeurs retenues, dans l'ordre de référence (dictionnaire, configuration).
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function themes(array $input): array
    {
        return array_values(array_intersect(array_keys((array) config('lacrue.themes')), (array) $input['themes']));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function regions(array $input): array
    {
        return array_values(array_intersect(array_keys((array) config('lacrue.regions')), (array) $input['regions']));
    }

    /**
     * Zones choisies : départements des régions cochées (décocher une région efface ses départements),
     * puis zones des autres pays, chacune une rubrique locale (ADR 048) ; dans l'ordre du fichier des lieux.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function subdivisions(array $input): array
    {
        $codes = (array) ($input['subdivisions'] ?? []);
        $grouped = app(Subdivisions::class)->byChosenRegion($codes, $this->regions($input));

        return [...array_merge([], ...array_values($grouped)), ...array_values(array_intersect($this->zoneCodes(), $codes))];
    }

    /** @return list<string> zones des pays sans régions au-dessus d'elles (provinces, cantons…), dans l'ordre du fichier */
    private function zoneCodes(): array
    {
        $zones = app(Subdivisions::class);

        return $zones->localZones(array_keys($zones->all()));
    }

    /**
     * Actualité locale, par pays, tous au même niveau (ADR 048) : pays rangés par ordre alphabétique,
     * et sous chacun ses zones (régions françaises avec leurs départements, provinces, cantons…).
     * Seuls les départements d'une région qui en compte plusieurs sont proposés.
     *
     * @return array<string, array{label: string, areas: array<string, array{label: string, children: array<string, string>}>}> pays => zones
     */
    public function localAreas(): array
    {
        $labels = (array) config('lacrue.country_labels');
        $countries = [];
        foreach (app(Subdivisions::class)->areasByCountry() as $country => $areas) {
            $countries[$country] = [
                'label' => (string) ($labels[$country] ?? $country),
                'areas' => array_map(static fn (array $a): array => ['label' => $a['label'], 'children' => count($a['children']) > 1 ? $a['children'] : []], $areas),
            ];
        }
        uasort($countries, static fn (array $a, array $b): int => strcoll($a['label'], $b['label']));

        return $countries;
    }

    /**
     * Départements proposés sous chaque région qui en compte plusieurs (une région d'outre-mer
     * n'en a qu'un : rien à préciser).
     *
     * @return array<string, array<string, string>> région => (code => nom)
     */
    public function departments(): array
    {
        $subdivisions = app(Subdivisions::class);
        $departments = [];
        foreach (array_keys((array) config('lacrue.regions')) as $region) {
            $list = $subdivisions->departments((string) $region);
            if (count($list) > 1) {
                $departments[(string) $region] = $list;
            }
        }

        return $departments;
    }

    /**
     * Pays choisis, traduits en codes de la colonne pays des médias (« qc » → QC).
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function countryCodes(array $input): array
    {
        $codes = [];
        foreach ((array) config('lacrue.countries') as $key => $country) {
            if (in_array($key, (array) $input['countries'], true)) {
                array_push($codes, ...(array) $country['codes']);
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Inverse de countryCodes() : les territoires dont tous les codes sont choisis.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function countryKeys(array $codes): array
    {
        $keys = [];
        foreach ((array) config('lacrue.countries') as $key => $country) {
            if ($codes !== [] && array_diff((array) $country['codes'], $codes) === []) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function formats(array $input): array
    {
        return array_values(array_intersect(array_keys(self::FORMATS), (array) $input['formats']));
    }

    /**
     * Médias écartés ou suivis en priorité, d'après les choix du formulaire.
     *
     * @param  array<string, mixed>  $input
     * @return array{excluded: list<int>, priority: list<int>}
     */
    public function mediaChoices(array $input): array
    {
        $excluded = [];
        $priority = [];
        foreach ((array) $input['media'] as $id => $choice) {
            match ($choice) {
                'subscribed', 'excluded' => $excluded[] = (int) $id,
                'priority' => $priority[] = (int) $id,
                default => null,
            };
        }

        return ['excluded' => $excluded, 'priority' => $priority];
    }

    /** « 07:00 » → « 7 h », « 18:30 » → « 18 h 30 ». */
    public static function hourLabel(string $time): string
    {
        [$h, $m] = explode(':', $time);

        return (int) $h.' h'.($m === '00' ? '' : ' '.$m);
    }

    /**
     * Médias repris de chaque pays proposé, pour le dire à côté de sa case.
     *
     * @param  Collection<int, Media>  $media
     * @return array<string, int> pays => nombre de médias
     */
    private function countryCounts(Collection $media): array
    {
        $byCode = $media->countBy(static fn (Media $m): string => (string) $m->country)->all();

        return array_map(static fn (array $c): int => array_sum(array_map(static fn (string $code): int => $byCode[$code] ?? 0, (array) $c['codes'])), (array) config('lacrue.countries'));
    }

    /** @return Collection<int, Media> médias repris, avec leurs thèmes et leurs flux */
    public function media(): Collection
    {
        return $this->media ??= Media::query()
            ->where('follow_status', FollowStatus::Included)
            ->with(['themes' => fn ($q) => $q->orderBy('rank'), 'feeds:id,media_id,url'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Thèmes de chaque média pour filtrer la liste : son thème par défaut, plus ceux de ses
     * articles des 30 derniers jours (un média généraliste publie en santé sans que ce soit
     * son thème par défaut).
     *
     * @param  Collection<int, Media>  $media
     * @return array<int, list<string>>
     */
    private function mediaThemes(Collection $media): array
    {
        $themes = [];
        foreach ($media as $item) {
            $themes[$item->id] = $item->themes->pluck('theme')->all();
        }

        $recent = DB::table('article_themes')
            ->join('articles', 'articles.id', '=', 'article_themes.article_id')
            ->where('articles.first_seen_at', '>=', Carbon::now()->subDays(30))
            ->whereIn('articles.media_id', array_keys($themes))
            ->distinct()
            ->get(['articles.media_id', 'article_themes.theme']);
        foreach ($recent as $row) {
            $themes[(int) $row->media_id][] = (string) $row->theme;
        }

        return array_map(static fn (array $list): array => array_values(array_unique($list)), $themes);
    }
}
