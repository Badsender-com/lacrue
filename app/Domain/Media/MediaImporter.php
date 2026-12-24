<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Enums\FollowStatus;
use App\Models\Media;
use Illuminate\Support\Facades\DB;

/**
 * Amorce la base à partir des lignes de medias.csv (ADR 014 : une fois en base, c'est la base qui fait foi).
 *
 * Un média absent est créé avec tout ce que dit le fichier : identité, flux, thèmes, réglages.
 * Un média déjà en base n'est jamais modifié sur ce qu'il a déjà : le fichier ne remplit qu'un champ
 * vide (région, infolettre, Mastodon, statut payant, description, thèmes s'il n'en a aucun), et tout
 * désaccord est signalé, pour être corrigé dans l'administration ou par le serveur MCP si le fichier a
 * raison. Les flux d'un média existant ne sont pas touchés. Relancer l'import ne crée pas de doublon
 * (clé : slug du média).
 */
final class MediaImporter
{
    public function __construct(private readonly Organizations $organizations) {}

    /** @param  list<MediaRow>  $rows */
    public function import(array $rows): ImportReport
    {
        $report = new ImportReport;

        DB::transaction(function () use ($rows, $report): void {
            foreach ($rows as $row) {
                $this->importRow($row, $report);
            }
        });

        return $report;
    }

    private function importRow(MediaRow $row, ImportReport $report): void
    {
        $media = Media::where('slug', $row->slug)->first();
        $media === null ? $this->create($row, $report) : $this->complete($media, $row, $report);

        if ($row->unknownThemeLabel !== null) {
            $report->warnings[] = "{$row->slug} : thème « {$row->unknownThemeLabel} » absent du dictionnaire, ignoré.";
        }
        if ($row->location !== null && $row->region === null) {
            $report->warnings[] = "{$row->slug} : lieu « {$row->location} » sans région connue (data/lieux.json).";
        }
    }

    private function create(MediaRow $row, ImportReport $report): void
    {
        $media = Media::create([
            'slug' => $row->slug,
            'name' => $row->name,
            'website_url' => $row->websiteUrl,
            'country' => $row->country,
            'has_newsletter' => $row->hasNewsletter,
            'region' => $row->region,
            'subdivisions' => $row->subdivisions === [] ? null : $row->subdivisions,
            'newsletter_url' => $row->newsletterUrl,
            'mastodon_url' => $row->mastodonUrl,
            'social_links' => $row->socialLinks === [] ? null : $row->socialLinks,
            'donation_url' => $row->donationUrl,
            'subscription_url' => $row->subscriptionUrl,
            'paywall_status' => $row->paywallStatus,
            'description' => $row->description,
        ] + ($row->excludedReason === null ? [] : ['follow_status' => FollowStatus::Excluded, 'excluded_reason' => $row->excludedReason]));
        $this->organizations->attachByName($media, $row->organizations);
        $report->mediaCreated++;

        if ($row->hasFeed()) {
            $media->feeds()->create([
                'url' => (string) $row->feedUrl,
                'format' => $row->feedFormat,
                'default_format' => $row->feedContentFormat,
                'cms' => $row->cms,
                'audit_status' => $row->auditStatus,
                'is_active' => $row->feedIsActive(),
                'interval_minutes' => $row->intervalMinutes,
            ]);
            $report->feedsCreated++;
        }
        foreach ($row->extraFeeds as $extra) {
            $media->feeds()->create(['url' => $extra['url'], 'default_format' => $extra['format'], 'is_active' => true, 'interval_minutes' => $row->intervalMinutes]);
            $report->feedsCreated++;
        }

        $this->addThemes($media, $row, $report);
    }

    private function complete(Media $media, MediaRow $row, ImportReport $report): void
    {
        $report->mediaUpdated++;
        foreach (['name' => [$row->name, 'nom'], 'website_url' => [$row->websiteUrl, 'site'], 'country' => [$row->country, 'pays']] as $attribute => [$value, $label]) {
            $this->warnIfDifferent($media, $attribute, $label, $value, $report);
        }
        $this->fillIfEmpty($media, 'region', 'région', $row->region, $report);
        if (($media->subdivisions ?? []) === [] && $row->subdivisions !== []) {
            $media->subdivisions = $row->subdivisions;
        }
        $this->fillIfEmpty($media, 'newsletter_url', 'adresse de l’infolettre', $row->newsletterUrl, $report);
        $this->fillIfEmpty($media, 'mastodon_url', 'compte Mastodon', $row->mastodonUrl, $report);
        $this->fillIfEmpty($media, 'donation_url', 'page de don', $row->donationUrl, $report);
        $this->fillIfEmpty($media, 'subscription_url', 'page d’abonnement', $row->subscriptionUrl, $report);
        if (($media->social_links ?? []) === [] && $row->socialLinks !== []) {
            $media->social_links = $row->socialLinks; // comme les autres champs : le fichier ne remplace pas la base
        }
        $this->fillIfEmpty($media, 'paywall_status', 'statut payant', $row->paywallStatus, $report);
        $this->fillIfEmpty($media, 'description', 'description', $row->description, $report);
        $media->save();
        $this->completeOrganizations($media, $row, $report);

        $urls = $media->feeds()->pluck('url')->all();
        foreach ([$row->feedUrl, ...array_column($row->extraFeeds, 'url')] as $url) {
            if ($url !== null && ! in_array($url, $urls, true)) {
                $report->warnings[] = "{$media->slug} : le fichier indique le flux « {$url} », absent de la base (à ajouter dans l’administration si le fichier a raison).";
            }
        }

        if (! $media->themes()->exists()) {
            $this->addThemes($media, $row, $report);
        }
    }

    /** Comme les autres champs : le fichier ne remplit qu'une liste vide, et signale ce qui manque à la base. */
    private function completeOrganizations(Media $media, MediaRow $row, ImportReport $report): void
    {
        if ($row->organizations === []) {
            return;
        }
        $current = $media->organizations()->get();
        if ($current->isEmpty()) {
            $this->organizations->attachByName($media, $row->organizations);

            return;
        }
        $missing = array_filter($row->organizations, fn (string $name): bool => ! $current->contains('id', $this->organizations->find($name)?->id));
        if ($missing !== []) {
            $report->warnings[] = "{$media->slug} : organisations en base « {$current->pluck('name')->implode(', ')} », gardées ; le fichier indique aussi « ".implode(', ', $missing).' » (à ajouter dans l’administration si le fichier a raison).';
        }
    }

    private function addThemes(Media $media, MediaRow $row, ImportReport $report): void
    {
        $themes = $row->themes !== [] ? $row->themes : ($row->defaultTheme === null ? [] : [$row->defaultTheme]);
        foreach ($themes as $rank => $theme) {
            $media->themes()->create(['theme' => $theme, 'rank' => $rank + 1]);
            $report->themesAdded++;
        }
    }

    private function warnIfDifferent(Media $media, string $attribute, string $label, ?string $value, ImportReport $report): void
    {
        $current = (string) $media->getAttribute($attribute);
        if ($value !== null && $current !== $value) {
            $report->warnings[] = "{$media->slug} : {$label} en base « {$current} », gardé ; le fichier indique « {$value} ».";
        }
    }

    private function fillIfEmpty(Media $media, string $attribute, string $label, \BackedEnum|string|null $value, ImportReport $report): void
    {
        if ($value === null) {
            return;
        }
        $current = $media->getAttribute($attribute);
        if ($current === null || $current === '') {
            $media->setAttribute($attribute, $value);

            return;
        }
        $plain = static fn (mixed $v): string => $v instanceof \BackedEnum ? (string) $v->value : (string) $v;
        if ($plain($current) !== $plain($value)) {
            $report->warnings[] = "{$media->slug} : {$label} en base « {$plain($current)} », gardé ; le fichier indique « {$plain($value)} » (à corriger dans l’administration si le fichier a raison).";
        }
    }
}
