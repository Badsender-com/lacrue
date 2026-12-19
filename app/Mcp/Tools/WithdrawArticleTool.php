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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('withdraw-article')]
#[Description('Retire un article des lettres (son identifiant, donné par media-articles, ou son adresse) : un article publié deux fois, ou dont la page est devenue introuvable. L’article reste en base pour que la collecte ne le reprenne pas ; restore l’y remet. La raison est interne (journal). Sans apply=true, essai seulement.')]
#[IsDestructive]
final class WithdrawArticleTool extends AdminTool
{
    public function handle(Request $request, ArticleEditor $editor): Response
    {
        $data = $request->validate([
            'article' => ['required'],
            'action' => ['required', 'in:withdraw,restore'],
            'reason' => ['required_if:action,withdraw', 'nullable', 'string', 'max:'.ArticleEditor::REASON_MAX],
        ]);
        $article = self::findArticle($data['article']);
        if ($article === null) {
            return Response::error('Article introuvable. Voir media-articles.');
        }

        return $this->write(
            $request,
            fn (): Article => $data['action'] === 'withdraw' ? $editor->withdraw($article, (string) $data['reason']) : $editor->restore($article),
            fn (Article $a): array => ['article_id' => $a->id, 'title' => $a->title, 'withdrawn' => $a->withdrawn_at !== null, 'note' => self::THIRD_PARTY],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'article' => $schema->string()->description('Identifiant de l’article (media-articles) ou son adresse.')->required(),
            'action' => $schema->string()->enum(['withdraw', 'restore'])->required(),
            'reason' => $schema->string()->description('Raison du retrait, obligatoire pour withdraw (« doublon de … », « page introuvable ») ; interne.'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
