<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Feeds\FeedEditor;
use App\Enums\ContentFormat;
use App\Models\Feed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update-feed')]
#[Description('Change l’adresse d’un flux (il a déménagé), son format par défaut, ou le désactive / réactive. Un flux ne se supprime pas. Sans apply=true, essai seulement.')]
final class UpdateFeedTool extends AdminTool
{
    public function handle(Request $request, FeedEditor $editor): Response
    {
        $data = $request->validate([
            'feed_id' => ['required', 'integer'],
            'url' => ['nullable', 'string', 'max:2048'],
            'format' => ['nullable', 'in:article,podcast,video,magazine,none'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $feed = Feed::find($data['feed_id']);
        if ($feed === null) {
            return Response::error('Flux introuvable. Voir get-media ou feed-health.');
        }
        $changes = [];
        if (isset($data['url'])) {
            $changes['url'] = $data['url'];
        }
        if (isset($data['format'])) {
            $changes['default_format'] = ContentFormat::tryFrom($data['format']);
        }
        if (isset($data['is_active'])) {
            $changes['is_active'] = (bool) $data['is_active'];
        }
        if ($changes === []) {
            return Response::error('Rien à changer : url, format ou is_active.');
        }

        return $this->write($request, fn (): Feed => $editor->update($feed, $changes));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'feed_id' => $schema->integer()->required(),
            'url' => $schema->string(),
            'format' => $schema->string()->enum(['article', 'podcast', 'video', 'magazine', 'none'])->description('none : d’après les fichiers joints.'),
            'is_active' => $schema->boolean(),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
