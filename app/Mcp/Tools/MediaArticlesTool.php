<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticlePlace;
use App\Models\ArticleTheme;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('media-articles')]
#[Description('Articles collectés d’un média, les plus récents d’abord, avec ce que l’instance en a compris : thèmes (et leur source), régions, format, genre enquête, contenu payant, catégories du flux. Sert à vérifier le classement d’un média et ce que son flux permet de personnaliser. Filtres : enquêtes seulement, format, flux.')]
#[IsReadOnly]
final class MediaArticlesTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'media' => ['required'],
            'investigation' => ['nullable', 'boolean'],
            'format' => ['nullable', 'in:article,podcast,video,magazine'],
            'feed_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }

        $query = Article::query()->where('media_id', $media->id)
            ->when(isset($data['investigation']), fn ($q) => $q->where('is_investigation', (bool) $data['investigation']))
            ->when(isset($data['format']), fn ($q) => $q->where('format', $data['format']))
            ->when(isset($data['feed_id']), fn ($q) => $q->where('feed_id', (int) $data['feed_id']));
        $total = (clone $query)->count();
        $articles = $query->with(['themes', 'places', 'categories'])
            ->latest('first_seen_at')->limit((int) ($data['limit'] ?? 30))->get();

        return $this->json([
            'media' => ['id' => $media->id, 'slug' => $media->slug, 'name' => $media->name],
            'total' => $total,
            'investigations' => Article::where('media_id', $media->id)->where('is_investigation', true)->count(),
            'note' => self::THIRD_PARTY,
            'articles' => $articles->map(fn (Article $a): array => [
                'id' => $a->id,
                'title' => mb_substr($a->title, 0, 200),
                'url' => $a->url,
                'seen' => $a->first_seen_at->format('Y-m-d'),
                'feed_id' => $a->feed_id,
                'format' => $a->format->value,
                'audio_url' => $a->audio_url,
                'investigation' => $a->is_investigation,
                'paywalled' => $a->paywalled->value,
                'language' => $a->language,
                'sponsored' => $a->is_sponsored,
                'in_excluded_category' => $a->in_excluded_category,
                'author' => $a->author,
                'wire' => $a->is_wire,
                'withdrawn' => $a->withdrawn_at === null ? null : ['at' => $a->withdrawn_at->format('Y-m-d'), 'reason' => $a->withdrawn_reason],
                'themes' => $a->themes->map(fn (ArticleTheme $t): string => $t->theme.' ('.$t->source->value.')')->values()->all(),
                'regions' => $a->places->map(fn (ArticlePlace $p): string => (string) $p->getAttribute('region'))->values()->all(),
                'categories' => $a->categories->where('origin', ArticleCategory::ORIGIN_FEED)->map(fn (ArticleCategory $c): string => (string) $c->getAttribute('value'))->values()->all(),
            ])->all(),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->description('Identifiant numérique ou slug du média.')->required(),
            'investigation' => $schema->boolean()->description('true : seulement les articles reconnus comme enquêtes ; false : les autres.'),
            'format' => $schema->string()->enum(['article', 'podcast', 'video', 'magazine']),
            'feed_id' => $schema->integer()->description('Un seul flux du média (voir get-media).'),
            'limit' => $schema->integer()->description('100 au plus.')->default(30),
        ];
    }
}
