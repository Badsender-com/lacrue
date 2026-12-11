<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Feeds\FeedTester;
use App\Models\Feed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('test-feed')]
#[Description('Lit une adresse de flux RSS ou Atom sans rien enregistrer : lisible ou non, plateforme (YouTube, SoundCloud…), format à donner au flux (suggested_format, à passer à add-feed ou update-feed), nombre d’articles, date du dernier, formats que donnerait la collecte avec ce format (articles, podcast, vidéo), cinq titres ; items_without_link et warning : éléments sans lien vers une page du site, jamais repris (erreur si aucun n’en a). Un flux plus lourd que la limite commune (10 Mo) se lit avec max_size_mb (20 au plus), la valeur à donner ensuite à add-feed ou update-feed. Seules les adresses web publiques sont lues.')]
#[IsReadOnly]
#[IsOpenWorld]
final class TestFeedTool extends AdminTool
{
    public function handle(Request $request, FeedTester $tester): Response
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2048'], 'max_size_mb' => ['nullable', 'integer', 'min:1', 'max:'.Feed::MAX_SIZE_MB_CEILING]]);
        $result = $tester->test($data['url'], isset($data['max_size_mb']) ? (int) $data['max_size_mb'] : null);
        $result['sample_titles'] = ['note' => self::THIRD_PARTY, 'items' => $result['sample_titles']];

        return $this->json($result);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('Adresse du flux (http ou https).')->required(),
            'max_size_mb' => $schema->integer()->min(1)->max(Feed::MAX_SIZE_MB_CEILING)->description('Taille maximale à accorder, en Mo, pour un flux plus lourd que la limite commune (10 Mo).'),
        ];
    }
}
