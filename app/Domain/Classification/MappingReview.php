<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Domain\Admin\AdminJournal;
use App\Enums\MappingStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Relecture humaine des correspondances catégorie → thème (T12).
 * Valider ou écarter une correspondance reclasse aussitôt les articles concernés.
 */
final class MappingReview
{
    public const REVIEWER = 'administration';

    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly ArticleClassifier $classifier,
        private readonly AdminJournal $journal,
    ) {}

    /**
     * Applique des décisions en une fois : [id => ['action' => 'validate'|'ignore', 'theme' => ?string]].
     * Les décisions « laisser » ne sont pas transmises.
     *
     * @param  array<int, array{action: string, theme?: ?string}>  $decisions
     * @return array{validated: int, ignored: int, reclassified: int}
     */
    public function apply(array $decisions): array
    {
        $result = ['validated' => 0, 'ignored' => 0, 'reclassified' => 0];
        $touched = [];

        DB::transaction(function () use ($decisions, &$result, &$touched): void {
            $mappings = CategoryMapping::query()->whereIn('id', array_keys($decisions))->get()->keyBy('id');

            foreach ($decisions as $id => $decision) {
                $mapping = $mappings->get($id);
                if ($mapping === null) {
                    continue;
                }

                if ($decision['action'] === 'validate') {
                    $this->validate($mapping, (string) ($decision['theme'] ?? ''));
                    $result['validated']++;
                } elseif ($decision['action'] === 'ignore') {
                    $this->ignore($mapping);
                    $result['ignored']++;
                } else {
                    continue;
                }
                $touched[] = $mapping;
            }
        });

        $result['reclassified'] = $this->reclassify($touched);

        return $result;
    }

    /**
     * Valide d'un coup toutes les suggestions en attente d'un média (correspondances proposées avec un thème).
     *
     * @return array{validated: int, reclassified: int}
     */
    public function validateSuggestionsFor(int $mediaId): array
    {
        $mappings = CategoryMapping::query()
            ->where('media_id', $mediaId)
            ->where('status', MappingStatus::Proposed)
            ->whereNotNull('theme')
            ->get();

        DB::transaction(function () use ($mappings): void {
            foreach ($mappings as $mapping) {
                $this->validate($mapping, (string) $mapping->theme);
            }
        });

        return ['validated' => $mappings->count(), 'reclassified' => $this->reclassify($mappings->all())];
    }

    private function validate(CategoryMapping $mapping, string $theme): void
    {
        if (! $this->dictionary->hasTheme($theme)) {
            throw new InvalidArgumentException("Thème inconnu : « {$theme} »");
        }

        $this->journal->record('mapping.validate', 'mapping', $mapping->id, (string) ($mapping->value ?? $mapping->normalized_value), ['status' => $mapping->status->value, 'theme' => $mapping->theme], ['status' => MappingStatus::Validated->value, 'theme' => $theme]);
        $mapping->forceFill([
            'theme' => $theme,
            'status' => MappingStatus::Validated,
            'validated_by' => self::REVIEWER,
            'validated_at' => now(),
        ])->save();
    }

    private function ignore(CategoryMapping $mapping): void
    {
        $this->journal->record('mapping.ignore', 'mapping', $mapping->id, (string) ($mapping->value ?? $mapping->normalized_value), ['status' => $mapping->status->value, 'theme' => $mapping->theme], ['status' => MappingStatus::Rejected->value, 'theme' => null]);
        $mapping->forceFill([
            'theme' => null,
            'status' => MappingStatus::Rejected,
            'validated_by' => self::REVIEWER,
            'validated_at' => now(),
        ])->save();
    }

    /**
     * Reclasse les articles qui portent ces catégories.
     *
     * @param  list<CategoryMapping>  $mappings
     */
    private function reclassify(array $mappings): int
    {
        if ($mappings === []) {
            return 0;
        }

        $articles = Article::query()->where(function ($query) use ($mappings): void {
            foreach ($mappings as $mapping) {
                $query->orWhere(fn ($q) => $q->where('media_id', $mapping->media_id)
                    ->whereHas('categories', fn ($c) => $c->where('normalized_value', $mapping->normalized_value)));
            }
        })->get();

        $this->classifier->forget();

        return $this->classifier->classify($articles);
    }
}
