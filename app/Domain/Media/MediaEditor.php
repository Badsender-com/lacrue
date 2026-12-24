<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Admin\AdminJournal;
use App\Domain\Classification\Dictionary;
use App\Domain\Feeds\FeedEditor;
use App\Domain\Images\ImagePurpose;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Enums\IndependenceStatus;
use App\Enums\PaywallStatus;
use App\Jobs\CopyMediaImage;
use App\Models\Media;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Création et modification d'un média, pour l'administration et le serveur MCP (ADR 014 : la base
 * fait foi). Mêmes règles de saisie partout, et chaque changement passe au journal.
 * Thèmes, statut payant et région passent par MediaSettings, qui reclasse les articles.
 */
final class MediaEditor
{
    /** Champs modifiables directement ; le reste a son chemin (thèmes, flux, suivi). */
    public const FIELDS = ['name', 'website_url', 'country', 'organizations', 'has_newsletter', 'newsletter_url', 'mastodon_url', 'social_links', 'donation_url', 'subscription_url', 'logo_url', 'favicon_url', 'description', 'team_note', 'outreach_note', 'contact_url', 'last_contacted_at', 'independence_status', 'independence_checked_at', 'reviewed_at', 'subdivisions'];

    /** Suivi interne de l'équipe, jamais publié : aucune page publique ni aucun export ne les montre. */
    public const INTERNAL_FIELDS = ['team_note', 'outreach_note', 'contact_url', 'last_contacted_at', 'independence_status', 'independence_checked_at', 'reviewed_at'];

    public function __construct(
        private readonly AdminJournal $journal,
        private readonly MediaSettings $settings,
        private readonly FeedEditor $feeds,
        private readonly FollowUp $followUp,
        private readonly Dictionary $dictionary,
        private readonly Organizations $organizations,
    ) {}

    /**
     * @param  array<string, mixed>  $data  champs de FIELDS, plus themes, paywall_status, region et feeds (liste de {url, format})
     */
    public function create(array $data): Media
    {
        $valid = Validator::make($data, [
            ...$this->rules(),
            'name' => ['required', 'string', 'max:150'],
            'website_url' => ['required', 'url:http,https', 'max:2048'],
            'themes' => ['array', 'max:'.MediaSettings::MAX_THEMES],
            'themes.*' => ['string', Rule::in(array_keys($this->dictionary->themeLabels()))],
            'paywall_status' => ['nullable', Rule::enum(PaywallStatus::class)],
            'region' => ['nullable', Rule::in(array_keys((array) config('lacrue.regions')))],
            'feeds' => ['array', 'max:5'],
            'feeds.*.url' => ['required', 'string', 'max:2048'],
            'feeds.*.format' => ['nullable', Rule::enum(ContentFormat::class)],
        ], $this->messages())->validate();

        if (Media::where('website_url', $valid['website_url'])->exists()) {
            throw ValidationException::withMessages(['website_url' => 'Un média a déjà ce site.']);
        }

        if (array_key_exists('social_links', $valid)) {
            $valid['social_links'] = SocialLinks::clean((array) $valid['social_links']) ?: null;
        }
        if (array_key_exists('contact_url', $valid)) {
            $valid['contact_url'] = self::contact($valid['contact_url']);
        }
        // Vérifiées avant toute écriture : une organisation inconnue ne laisse pas de fiche à moitié créée.
        $organizations = $this->organizations->resolve((array) ($valid['organizations'] ?? []));
        $media = Media::create([
            'slug' => $this->uniqueSlug((string) $valid['name']),
            'country' => 'FR',
            'has_newsletter' => false,
            ...array_diff_key(array_intersect_key($valid, array_flip(self::FIELDS)), ['organizations' => true]),
        ]);
        if (($valid['newsletter_url'] ?? null) !== null) {
            $media->update(['has_newsletter' => true]);
        }
        $this->organizations->sync($media, $organizations);
        $this->journal->record('media.create', 'media', $media->id, $media->name, [], $this->snapshot($media));

        $this->settings->apply([$media->id => [
            'themes' => array_values($valid['themes'] ?? []),
            'paywall' => $valid['paywall_status'] ?? null,
            'region' => $valid['region'] ?? null,
        ]]);
        foreach ($valid['feeds'] ?? [] as $feed) {
            $this->feeds->add($media, (string) $feed['url'], isset($feed['format']) ? ContentFormat::from((string) $feed['format']) : null);
        }
        $this->followUp->refreshOne($media->refresh());
        $this->copyImages($media, ['logo_url', 'favicon_url']);

        return $media->refresh();
    }

    /** @param  array<string, mixed>  $changes  champs de FIELDS */
    public function update(Media $media, array $changes): Media
    {
        $changes = array_intersect_key($changes, array_flip(self::FIELDS));
        $valid = Validator::make($changes, $this->rules(), $this->messages())->validate();
        if (isset($valid['website_url']) && Media::where('website_url', trim((string) $valid['website_url']))->whereKeyNot($media->id)->exists()) {
            throw ValidationException::withMessages(['website_url' => 'Un média a déjà ce site.']);
        }

        $organizations = array_key_exists('organizations', $valid) ? $this->organizations->resolve((array) $valid['organizations']) : null;

        $before = $this->snapshot($media);
        unset($valid['organizations']);
        foreach ($valid as $field => $value) {
            if ($field === 'social_links') {
                $value = SocialLinks::clean(is_array($value) ? $value : []) ?: null;
            }
            if ($field === 'subdivisions') {
                $value = Subdivisions::clean(is_array($value) ? $value : null);
            }
            if ($field === 'contact_url') {
                $value = self::contact($value);
            }
            $media->setAttribute($field, is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value);
        }
        if ($media->newsletter_url !== null) {
            $media->has_newsletter = true;
        }
        $media->save();
        if ($organizations !== null) {
            $this->organizations->sync($media, $organizations);
        }
        $this->journal->record('media.update', 'media', $media->id, $media->name, $before, $this->snapshot($media));
        $this->copyImages($media, array_keys($media->getChanges()));

        return $media;
    }

    /**
     * Logo et favicon nouveaux : copiés tout de suite par la file d'attente, pour que la fiche les
     * montre sans attendre le passage régulier de lacrue:cache-images (qui reste le filet de sécurité).
     *
     * @param  list<string>  $fields  champs qui viennent de changer
     */
    private function copyImages(Media $media, array $fields): void
    {
        foreach (['logo_url' => ImagePurpose::Logo, 'favicon_url' => ImagePurpose::Icon] as $field => $purpose) {
            $url = $media->getAttribute($field);
            if (in_array($field, $fields, true) && is_string($url) && $url !== '') {
                CopyMediaImage::dispatch($url, $purpose)->afterCommit();
            }
        }
    }

    /**
     * Thèmes par défaut (deux au plus), statut payant, région ; null : inchangé. Reclasse les articles.
     *
     * @param  list<string>|null  $themes
     * @return array{changed: int, reclassified: int}
     */
    public function settings(Media $media, ?array $themes = null, PaywallStatus|string|null $paywall = '', ?string $region = '', ?bool $singleSubject = null): array
    {
        // Mêmes règles que create(), pour l'administration comme pour le serveur MCP.
        Validator::make([
            'themes' => $themes ?? [],
            'paywall_status' => $paywall instanceof PaywallStatus || $paywall === '' ? null : $paywall,
            'region' => $region === '' ? null : $region,
        ], [
            'themes' => ['array', 'max:'.MediaSettings::MAX_THEMES],
            'themes.*' => ['string', 'distinct', Rule::in(array_keys($this->dictionary->themeLabels()))],
            'paywall_status' => ['nullable', Rule::enum(PaywallStatus::class)],
            'region' => ['nullable', Rule::in(array_keys((array) config('lacrue.regions')))],
        ], $this->messages())->validate();

        $media->load(['themes' => fn ($q) => $q->orderBy('rank')]);

        return $this->settings->apply([$media->id => [
            'themes' => $themes ?? $media->themes->pluck('theme')->all(),
            'paywall' => $paywall === '' ? $media->paywall_status?->value : ($paywall instanceof PaywallStatus ? $paywall->value : $paywall),
            'region' => $region === '' ? $media->region : $region,
            'single_subject' => $singleSubject,
        ]]);
    }

    /** Écarte un média, avec une raison publiée sur sa fiche. */
    public function exclude(Media $media, string $reason): Media
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['excluded_reason' => 'Indiquez pourquoi ce média est écarté (1000 caractères au plus).']);
        }
        $before = $this->snapshot($media);
        $media->fill(['follow_status' => FollowStatus::Excluded, 'follow_reason' => null, 'excluded_reason' => $reason, 'follow_updated_at' => now()])->save();
        $this->journal->record('media.exclude', 'media', $media->id, $media->name, $before, $this->snapshot($media));

        return $media;
    }

    /** Rend la décision au diagnostic : repris ou pas encore repris. */
    public function reinstate(Media $media): Media
    {
        if ($media->follow_status !== FollowStatus::Excluded) {
            return $media;
        }
        $before = $this->snapshot($media);
        $media->fill(['follow_status' => null, 'excluded_reason' => null])->save();
        $this->followUp->refreshOne($media);
        $this->journal->record('media.reinstate', 'media', $media->id, $media->name, $before, $this->snapshot($media->refresh()));

        return $media;
    }

    /** Adresse email seule : écrite mailto:, pour qu'elle s'ouvre d'un clic. Vide : null. */
    private static function contact(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? 'mailto:'.$value : $value;
    }

    /** @return array<string, mixed> */
    public function snapshot(Media $media): array
    {
        return [
            ...collect(self::FIELDS)->mapWithKeys(fn (string $f): array => [$f => match (true) {
                $f === 'organizations' => $media->organizations()->pluck('name')->all(),
                $media->getAttribute($f) instanceof \DateTimeInterface => $media->getAttribute($f)->format('Y-m-d'),
                $media->getAttribute($f) instanceof \BackedEnum => $media->getAttribute($f)->value,
                default => $media->getAttribute($f),
            }])->all(),
            'follow_status' => $media->follow_status?->value,
            'excluded_reason' => $media->excluded_reason,
        ];
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'website_url' => ['sometimes', 'required', 'url:http,https', 'max:2048'],
            'country' => ['sometimes', 'required', Rule::in(array_keys((array) config('lacrue.country_labels')))],
            // Organisations dont le média est membre (ADR 050) : slugs ou noms connus, vérifiés par Organizations.
            'organizations' => ['nullable', 'array', 'max:'.Organizations::MAX],
            'organizations.*' => ['string', 'max:255'],
            'has_newsletter' => ['sometimes', 'boolean'],
            'newsletter_url' => ['nullable', 'url:http,https', 'max:2048'],
            'mastodon_url' => ['nullable', 'url:https', 'max:2048'],
            // Autres réseaux : adresses https, le nom du réseau se déduit de l'adresse (SocialLinks).
            'social_links' => ['nullable', 'array', 'max:'.SocialLinks::MAX],
            'social_links.*' => ['string', 'url:https', 'max:2048'],
            'donation_url' => ['nullable', 'url:http,https', 'max:2048'],
            'subscription_url' => ['nullable', 'url:http,https', 'max:2048'],
            // Logo : copié par l'instance (lacrue:cache-images), jamais chargé chez le média par un lecteur (ADR 019).
            'logo_url' => ['nullable', 'url:http,https', 'max:2048'],
            // Favicon : copié comme une icône (PNG carré), gardé pour la lettre (ADR 019).
            'favicon_url' => ['nullable', 'url:http,https', 'max:2048'],
            'description' => ['nullable', 'string', 'max:300'],
            'team_note' => ['nullable', 'string', 'max:5000'],
            // Prise de contact (jamais publiée) : ce qu'on veut dire au média, et comment le joindre.
            'outreach_note' => ['nullable', 'string', 'max:5000'],
            'contact_url' => ['nullable', 'string', 'max:2048', static function (string $attribute, mixed $value, \Closure $fail): void {
                $value = trim((string) $value);
                $email = preg_replace('/^mailto:/i', '', $value);
                if ($value !== '' && ! Str::isUrl($value, ['http', 'https']) && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $fail('Le contact est l’adresse http(s) d’une page de contact, ou l’adresse email générique que publie le média.');
                }
            }],
            'last_contacted_at' => ['nullable', 'date', 'before_or_equal:today'],
            // Suivi interne des revues de fiche (jamais publié) ; le détail va dans team_note.
            'independence_status' => ['nullable', Rule::enum(IndependenceStatus::class)],
            'independence_checked_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reviewed_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            // Zones d'un média local (ADR 037) : codes de data/lieux.json ; un pays manquant s'y ajoute d'abord.
            'subdivisions' => ['nullable', 'array', 'max:'.Subdivisions::MAX],
            'subdivisions.*' => ['string', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! app(Subdivisions::class)->has(strtoupper(trim((string) $value)))) {
                    $fail('Zone inconnue : « '.$value.' ». Codes ISO 3166-2 de data/lieux.json (FR-38, BE-WLG, CH-GE, QC-06) ; un pays absent s’ajoute d’abord au fichier.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'last_contacted_at.before_or_equal' => 'La date du dernier contact ne peut pas être dans le futur.',
            'independence_status.enum' => 'Indépendance : ok (rien à signaler), watch (à surveiller), alert (alerte), ou vide si pas encore vérifiée.',
            'independence_checked_at.date_format' => 'La date de vérification de l’indépendance s’écrit AAAA-MM-JJ.',
            'independence_checked_at.before_or_equal' => 'La date de vérification de l’indépendance ne peut pas être dans le futur.',
            'reviewed_at.date_format' => 'La date de la dernière revue s’écrit AAAA-MM-JJ.',
            'reviewed_at.before_or_equal' => 'La date de la dernière revue ne peut pas être dans le futur.',
            'description.max' => 'La description tient en 300 caractères au plus.',
            'mastodon_url.url' => 'Le compte Mastodon doit être une adresse https://…',
            'social_links.*.url' => 'Chaque compte de réseau social doit être une adresse https://…',
            'social_links.max' => 'Dix comptes de réseaux sociaux au plus.',
            'organizations.max' => 'Vingt organisations au plus pour un média.',
            'subdivisions.max' => 'Trente zones au plus pour un média local.',
            'donation_url.url' => 'La page de don doit être une adresse http:// ou https://.',
            'subscription_url.url' => 'La page d’abonnement doit être une adresse http:// ou https://.',
            'logo_url.url' => 'Le logo doit être une adresse d’image http:// ou https://.',
            'favicon_url.url' => 'Le favicon doit être une adresse d’image http:// ou https://.',
            'newsletter_url.url' => 'L’adresse d’inscription à l’infolettre doit commencer par http:// ou https://.',
            'website_url.url' => 'Le site doit être une adresse http:// ou https://.',
            'country.in' => 'Pays inconnu : utilisez un code de config/lacrue.php (FR, BE, CH…).',
            'themes.*.in' => 'Ce thème n’existe pas dans le dictionnaire.',
            'themes.*.distinct' => 'Un média ne peut pas avoir deux fois le même thème.',
            'themes.max' => 'Deux thèmes par défaut au plus.',
            'paywall_status.enum' => 'Statut payant : gratuit, mixte ou payant, ou non renseigné.',
            'name.required' => 'Le nom du média est obligatoire.',
            'website_url.required' => 'L’adresse du site est obligatoire.',
            'region.in' => 'Cette région n’existe pas.',
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'media';
        $slug = $base;
        for ($i = 2; Media::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
