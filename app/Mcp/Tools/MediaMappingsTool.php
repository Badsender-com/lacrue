<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\MappingStatus;
use App\Models\CategoryMapping;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('media-mappings')]
#[Description('Catégories d’un média et leur correspondance avec un thème : en attente (par défaut), validées, écartées, hors sélection ou toutes, avec le nombre d’articles et l’identifiant à passer à review-mappings.')]
#[IsReadOnly]
final class MediaMappingsTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'media' => ['required'],
            'status' => ['nullable', 'in:proposed,validated,rejected,excluded,all'],
        ]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }
        $status = (string) ($data['status'] ?? 'proposed');

        $mappings = CategoryMapping::query()->where('media_id', $media->id)
            ->when($status !== 'all', fn ($q) => $q->where('status', MappingStatus::from($status)))
            ->orderByDesc('articles_count')->orderBy('id')->get();

        return $this->json([
            'media' => ['id' => $media->id, 'slug' => $media->slug, 'name' => $media->name],
            'status' => $status,
            'count' => $mappings->count(),
            'note' => self::THIRD_PARTY,
            'mappings' => $mappings->map(fn (CategoryMapping $m): array => [
                'mapping_id' => $m->id,
                'category' => $m->value ?? $m->normalized_value,
                'status' => $m->status->value,
                'theme' => $m->theme,
                'articles' => $m->articles_count,
            ])->all(),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->description('Identifiant numérique ou slug du média.')->required(),
            'status' => $schema->string()->enum(['proposed', 'validated', 'rejected', 'excluded', 'all'])->description('proposed : en attente ; excluded : hors sélection.')->default('proposed'),
        ];
    }
}
