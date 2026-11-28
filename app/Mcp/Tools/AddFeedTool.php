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

#[Name('add-feed')]
#[Description('Ajoute un flux à un média : un flux de podcast, de vidéo, ou le flux principal s’il n’en a pas. Testez-le d’abord avec test-feed. Sans apply=true, essai seulement.')]
final class AddFeedTool extends AdminTool
{
    public function handle(Request $request, FeedEditor $editor): Response
    {
        $data = $request->validate([
            'media' => ['required'],
            'url' => ['required', 'string', 'max:2048'],
            'format' => ['nullable', 'in:article,podcast,video,magazine'],
        ]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }

        return $this->write(
            $request,
            fn (): Feed => $editor->add($media, $data['url'], ContentFormat::tryFrom((string) ($data['format'] ?? ''))),
            fn (Feed $f): array => ['feed_id' => $f->id, 'media_status_after' => $media->follow_status?->value],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->description('Identifiant ou slug.')->required(),
            'url' => $schema->string()->description('Adresse du flux.')->required(),
            'format' => $schema->string()->enum(['article', 'podcast', 'video', 'magazine'])->description('Format par défaut des articles du flux ; vide : d’après les fichiers joints.'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
