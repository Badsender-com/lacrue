<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Classification\Dictionary;
use App\Enums\AuditStatus;
use App\Enums\FollowStatus;
use App\Enums\PaywallStatus;
use App\Models\Feed;
use App\Models\Media;

/**
 * Écrit la liste des médias de la base dans le format de medias.csv (ADR 014) : sauvegarde lisible,
 * amorçage d'une autre instance. Relu par MediaCsvReader, il redonne les mêmes médias. N'exporte ni
 * la note de l'équipe ni la date de contact, ni l'état de collecte : seulement ce qui peut être public.
 */
final class MediaCsvExporter
{
    public const COLUMNS = [
        'slug', 'nom', 'site', 'pays', 'region', 'zones', 'reseau', 'infolettre', 'inscription_infolettre', 'mastodon', 'reseaux_sociaux', 'don', 'abonnement',
        'flux', 'format', 'format_contenu', 'cms', 'etat_audit', 'intervalle_releve_min', 'autres_flux',
        'themes', 'theme_defaut_propose', 'statut_payant', 'description', 'raison_ecart',
    ];

    private const AUDIT = ['ok' => AuditStatus::Ok, 'casse' => AuditStatus::Broken, 'en_sommeil' => AuditStatus::Dormant];

    private const PAYWALL = ['gratuit' => PaywallStatus::Free, 'mixte' => PaywallStatus::Mixed, 'payant' => PaywallStatus::Paid];

    private const COUNTRIES = ['INT' => 'International', 'EU' => 'UE'];

    public function __construct(private readonly Dictionary $dictionary) {}

    /** @param  resource  $stream */
    public function write($stream): int
    {
        fputcsv($stream, self::COLUMNS, ',', '"', '');
        $labels = $this->dictionary->themeLabels();
        $count = 0;
        Media::query()
            ->with(['organizations', 'feeds' => fn ($q) => $q->orderBy('id'), 'themes' => fn ($q) => $q->orderBy('rank')])
            ->orderBy('slug')
            ->chunk(200, function ($media) use ($stream, $labels, &$count): void {
                foreach ($media as $item) {
                    fputcsv($stream, $this->row($item, $labels), ',', '"', '');
                    $count++;
                }
            });

        return $count;
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<string>
     */
    private function row(Media $media, array $labels): array
    {
        /** @var Feed|null $main */
        $main = $media->feeds->first();
        $extra = $media->feeds->slice(1)->map(fn (Feed $f): string => ($f->default_format === null ? '' : $f->default_format->value.':').$f->url)->implode(' ');
        $themes = $media->themes->pluck('theme')->all();

        $values = [
            'slug' => $media->slug,
            'nom' => $media->name,
            'site' => $media->website_url,
            'pays' => self::COUNTRIES[$media->country] ?? (string) $media->country,
            'region' => (string) $media->region,
            'zones' => implode(' ', $media->subdivisions ?? []),
            'reseau' => $media->organizations->pluck('name')->implode(' '.Organizations::SEPARATOR.' '),
            'infolettre' => $media->has_newsletter ? 'oui' : 'non',
            'inscription_infolettre' => (string) $media->newsletter_url,
            'mastodon' => (string) $media->mastodon_url,
            'reseaux_sociaux' => implode(' ', $media->social_links ?? []),
            'don' => (string) $media->donation_url,
            'abonnement' => (string) $media->subscription_url,
            'flux' => (string) $main?->url,
            'format' => (string) $main?->getAttribute('format'),
            'format_contenu' => (string) $main?->default_format?->value,
            'cms' => (string) $main?->getAttribute('cms'),
            'etat_audit' => (string) array_search($main?->audit_status, self::AUDIT, true),
            'intervalle_releve_min' => $main === null ? '' : (string) $main->interval_minutes,
            'autres_flux' => $extra,
            'themes' => implode(' ', $themes),
            'theme_defaut_propose' => $themes === [] ? '' : ($labels[$themes[0]] ?? ''),
            'statut_payant' => (string) array_search($media->paywall_status, self::PAYWALL, true),
            'description' => (string) $media->description,
            'raison_ecart' => $media->follow_status === FollowStatus::Excluded ? (string) $media->excluded_reason : '',
        ];

        // Une cellule qui commence par = + - @ serait lue comme une formule par un tableur : on la
        // préfixe d'une apostrophe, que MediaCsvReader retire à la relecture.
        return array_values(array_map(static fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v, $values));
    }
}
