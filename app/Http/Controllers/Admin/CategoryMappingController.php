<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\MappingReview;
use App\Enums\MappingStatus;
use App\Http\Controllers\Controller;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Validation des correspondances catégorie → thème proposées (T12). */
final class CategoryMappingController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request, Dictionary $dictionary): View
    {
        $mediaId = $request->integer('media') ?: null;
        $filter = (string) $request->query('filtre', 'toutes');

        $query = CategoryMapping::query()
            ->with('media:id,name,slug')
            ->where('status', MappingStatus::Proposed)
            ->when($mediaId !== null, fn ($q) => $q->where('media_id', $mediaId))
            ->when($filter === 'avec-suggestion', fn ($q) => $q->whereNotNull('theme'))
            ->when($filter === 'sans-suggestion', fn ($q) => $q->whereNull('theme'))
            ->orderByDesc('articles_count')
            ->orderBy('id');

        $mappings = $query->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.mappings', [
            'mappings' => $mappings,
            'examples' => $this->examples($mappings->items()),
            'themes' => $dictionary->themeLabels(),
            'mediaFilter' => $mediaId,
            'filter' => $filter,
            'mediaOptions' => Media::query()
                ->whereHas('categoryMappings', fn ($q) => $q->where('status', MappingStatus::Proposed))
                ->withCount(['categoryMappings as proposed_count' => fn ($q) => $q->where('status', MappingStatus::Proposed)])
                ->orderBy('name')->get(['id', 'name']),
            'selectedMedia' => $mediaId === null ? null : Media::query()->withCount([
                'categoryMappings as suggestions_count' => fn ($q) => $q->where('status', MappingStatus::Proposed)->whereNotNull('theme'),
            ])->find($mediaId),
            'totals' => CategoryMapping::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function update(Request $request, MappingReview $review, Dictionary $dictionary): RedirectResponse
    {
        $data = $request->validate([
            'decisions' => ['array'],
            'decisions.*.action' => ['required', Rule::in(['keep', 'validate', 'ignore'])],
            'decisions.*.theme' => ['nullable', 'required_if:decisions.*.action,validate', Rule::in(array_keys($dictionary->themeLabels()))],
        ], [
            'decisions.*.theme.required_if' => 'Choisissez un thème pour chaque correspondance à valider.',
            'decisions.*.theme.in' => 'Ce thème n’existe pas dans le dictionnaire.',
        ]);

        /** @var array<int, array{action: string, theme?: ?string}> $decisions */
        $decisions = array_filter($data['decisions'] ?? [], fn (array $d): bool => $d['action'] !== 'keep');
        $result = $review->apply($decisions);

        return back()->with('status', sprintf(
            '%d validées, %d écartées ; %d articles reclassés.',
            $result['validated'], $result['ignored'], $result['reclassified'],
        ));
    }

    public function validateMedia(Media $media, MappingReview $review): RedirectResponse
    {
        $result = $review->validateSuggestionsFor($media->id);

        return back()->with('status', sprintf(
            '%s : %d suggestions validées ; %d articles reclassés.',
            $media->name, $result['validated'], $result['reclassified'],
        ));
    }

    /**
     * Deux titres d'articles par correspondance, pour juger sur pièce.
     *
     * @param  array<int, CategoryMapping>  $mappings
     * @return array<int, list<string>> id de correspondance => titres
     */
    private function examples(array $mappings): array
    {
        if ($mappings === []) {
            return [];
        }

        $rows = DB::table('article_categories')
            ->join('articles', 'articles.id', '=', 'article_categories.article_id')
            ->whereIn('articles.media_id', array_unique(array_map(fn (CategoryMapping $m): int => $m->media_id, $mappings)))
            ->whereIn('article_categories.normalized_value', array_unique(array_map(fn (CategoryMapping $m): string => $m->normalized_value, $mappings)))
            ->orderByDesc('articles.first_seen_at')
            ->get(['articles.media_id', 'article_categories.normalized_value', 'articles.title']);

        $byKey = [];
        foreach ($rows as $row) {
            $key = $row->media_id.'|'.$row->normalized_value;
            if (count($byKey[$key] ?? []) < 2) {
                $byKey[$key][] = (string) $row->title;
            }
        }

        $examples = [];
        foreach ($mappings as $mapping) {
            $examples[$mapping->id] = $byKey[$mapping->media_id.'|'.$mapping->normalized_value] ?? [];
        }

        return $examples;
    }
}
