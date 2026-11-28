<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Enums\ThemeSource;
use Illuminate\Support\Facades\DB;

/**
 * Thèmes dominants des articles d'un média, d'après les mots et les catégories validées :
 * une aide pour choisir ses thèmes par défaut, jamais appliquée sans relecture.
 */
final class ThemeSuggestions
{
    /**
     * @param  list<int>  $mediaIds
     * @return array<int, array{articles: int, themes: list<array{theme: string, share: int}>}> id du média => articles classés par le texte, deux thèmes les plus fréquents (part en %)
     */
    public function forMedia(array $mediaIds): array
    {
        if ($mediaIds === []) {
            return [];
        }

        $sources = [ThemeSource::Keywords->value, ThemeSource::Category->value];

        $totals = DB::table('articles')
            ->whereIn('media_id', $mediaIds)
            ->whereExists(fn ($q) => $q->from('article_themes')->whereColumn('article_themes.article_id', 'articles.id')->whereIn('source', $sources))
            ->groupBy('media_id')
            ->selectRaw('media_id, count(*) as n')
            ->pluck('n', 'media_id');

        $rows = DB::table('article_themes')
            ->join('articles', 'articles.id', '=', 'article_themes.article_id')
            ->whereIn('articles.media_id', $mediaIds)
            ->whereIn('article_themes.source', $sources)
            ->groupBy('articles.media_id', 'article_themes.theme')
            ->selectRaw('articles.media_id as media_id, article_themes.theme as theme, count(distinct articles.id) as n')
            ->orderByDesc('n')
            ->get();

        $suggestions = [];
        foreach ($rows as $row) {
            $mediaId = (int) $row->media_id;
            $total = (int) ($totals[$mediaId] ?? 0);
            $suggestions[$mediaId] ??= ['articles' => $total, 'themes' => []];
            if ($total > 0 && count($suggestions[$mediaId]['themes']) < 2) {
                $suggestions[$mediaId]['themes'][] = ['theme' => (string) $row->theme, 'share' => (int) round(100 * $row->n / $total)];
            }
        }

        return $suggestions;
    }
}
