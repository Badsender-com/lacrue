<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Admin\AdminJournal;
use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\Dictionary;
use App\Enums\PaywallStatus;
use App\Models\Article;
use App\Models\Media;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Réglages éditoriaux d'un média, faits à la main (T13) : un ou deux thèmes par défaut,
 * statut payant, région d'un média local. Un changement reclasse les articles du média.
 */
final class MediaSettings
{
    public const MAX_THEMES = 2;

    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly ArticleClassifier $classifier,
        private readonly AdminJournal $journal,
    ) {}

    /**
     * @param  array<int, array{themes: list<string>, paywall: ?string, region: ?string, single_subject?: ?bool}>  $settings  id du média => réglages ; single_subject absent ou null : inchangé
     * @return array{changed: int, reclassified: int}
     */
    public function apply(array $settings): array
    {
        $changed = [];

        DB::transaction(function () use ($settings, &$changed): void {
            $media = Media::query()->with(['themes' => fn ($q) => $q->orderBy('rank')])->whereIn('id', array_keys($settings))->get()->keyBy('id');

            foreach ($settings as $id => $wanted) {
                $item = $media->get($id);
                if ($item instanceof Media && $this->applyOne($item, $wanted)) {
                    $changed[] = $item->id;
                }
            }
        });

        if ($changed === []) {
            return ['changed' => 0, 'reclassified' => 0];
        }

        $this->classifier->forget();
        $reclassified = 0;
        Article::query()->whereIn('media_id', $changed)->chunkById(500, function ($articles) use (&$reclassified): void {
            $reclassified += $this->classifier->classify($articles);
        });

        return ['changed' => count($changed), 'reclassified' => $reclassified];
    }

    /** @param  array{themes: list<string>, paywall: ?string, region: ?string, single_subject?: ?bool}  $wanted */
    private function applyOne(Media $media, array $wanted): bool
    {
        $themes = array_values(array_unique(array_filter($wanted['themes'], fn (string $t): bool => $t !== '')));
        if (count($themes) > self::MAX_THEMES) {
            throw new InvalidArgumentException('Deux thèmes par défaut au plus.');
        }
        foreach ($themes as $theme) {
            if (! $this->dictionary->hasTheme($theme)) {
                throw new InvalidArgumentException("Thème inconnu : « {$theme} »");
            }
        }

        $paywall = $wanted['paywall'] === null || $wanted['paywall'] === '' ? null : PaywallStatus::from($wanted['paywall']);
        $region = $wanted['region'] === '' ? null : $wanted['region'];

        $current = $media->themes->pluck('theme')->all();
        $before = ['themes' => $current, 'paywall_status' => $media->paywall_status?->value, 'region' => $media->region, 'single_subject' => (bool) $media->single_subject];
        $themesChanged = $current !== $themes;
        $media->paywall_status = $paywall;
        $media->region = $region;
        if (isset($wanted['single_subject'])) {
            // Média sur un seul sujet : son thème principal est toujours gardé (ADR 043).
            $media->single_subject = $wanted['single_subject'];
        }
        $otherChanged = $media->isDirty();

        if (! $themesChanged && ! $otherChanged) {
            return false;
        }

        $media->save();
        if ($themesChanged) {
            $media->themes()->delete();
            foreach ($themes as $rank => $theme) {
                $media->themes()->create(['theme' => $theme, 'rank' => $rank + 1]);
            }
        }
        $this->journal->record('media.settings', 'media', $media->id, $media->name, $before, ['themes' => $themes, 'paywall_status' => $paywall?->value, 'region' => $region, 'single_subject' => (bool) $media->single_subject]);

        return true;
    }
}
