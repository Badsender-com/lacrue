<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\MappingStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('classification-gaps')]
#[Description('Ce qui reste à ranger : articles récents sans aucun thème (exemples), et catégories de médias en attente de correspondance (les plus fréquentes, avec le thème suggéré). Sert à choisir des racines à ajouter ou des correspondances à valider.')]
#[IsReadOnly]
final class ClassificationGapsTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $days = (int) ($data['days'] ?? 14);
        $limit = (int) ($data['limit'] ?? 20);

        $unclassified = Article::query()->with('media:id,name')
            ->where('first_seen_at', '>=', now()->subDays($days))
            ->doesntHave('themes')
            ->latest('first_seen_at');

        return $this->json([
            'unclassified_articles' => [
                'count' => (clone $unclassified)->count(),
                'note' => self::THIRD_PARTY,
                'examples' => $unclassified->limit($limit)->get(['id', 'media_id', 'title', 'url'])
                    ->map(fn (Article $a): array => ['media' => $a->media?->name, 'title' => mb_substr($a->title, 0, 200), 'url' => $a->url])->all(),
            ],
            'pending_mappings' => CategoryMapping::query()->with('media:id,name')
                ->where('status', MappingStatus::Proposed)
                ->orderByDesc('articles_count')->limit($limit)->get()
                ->map(fn (CategoryMapping $m): array => [
                    'mapping_id' => $m->id,
                    'media' => $m->media?->name,
                    'category' => $m->value ?? $m->normalized_value,
                    'articles' => $m->articles_count,
                    'suggested_theme' => $m->theme,
                ])->all(),
            'pending_mappings_total' => CategoryMapping::where('status', MappingStatus::Proposed)->count(),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->description('Articles vus depuis N jours (90 au plus).')->default(14),
            'limit' => $schema->integer()->default(20),
        ];
    }
}
