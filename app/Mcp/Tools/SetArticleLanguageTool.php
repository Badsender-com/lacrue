<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Feeds\ArticleEditor;
use App\Models\Article;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set-article-language')]
#[Description('Corrige la langue d’un article (son identifiant, ou son adresse), quand ni son flux ni son adresse ne la disent : un article en anglais dans un flux français. Seuls les articles dans les langues de l’instance entrent dans les lettres ; none : langue inconnue (l’article passe). Pour tout un flux, voir update-feed language. Sans apply=true, essai seulement.')]
final class SetArticleLanguageTool extends AdminTool
{
    public function handle(Request $request, ArticleEditor $editor): Response
    {
        $data = $request->validate([
            'article' => ['required'],
            'language' => ['required', 'string', 'max:8'],
        ]);
        $article = self::findArticle($data['article']);
        if ($article === null) {
            return Response::error('Article introuvable. Voir media-articles.');
        }
        $language = $data['language'] === 'none' ? null : $data['language'];

        return $this->write(
            $request,
            fn (): Article => $editor->setLanguage($article, $language),
            fn (Article $a): array => ['article_id' => $a->id, 'title' => $a->title, 'language' => $a->language, 'note' => self::THIRD_PARTY],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'article' => $schema->string()->description('Identifiant de l’article (media-articles) ou son adresse.')->required(),
            'language' => $schema->string()->description('Code sur deux lettres (« en », « br ») ; none : langue inconnue.')->required(),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
