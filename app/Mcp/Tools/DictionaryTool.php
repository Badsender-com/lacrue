<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Classification\UrlSections;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('dictionary')]
#[Description('Racines de mots de chaque thème, et mots exclus (exclusions : un mot exclu ne compte pour aucune racine de son thème). Avec « text », dit aussi quels thèmes le dictionnaire reconnaîtrait dans ce texte (un titre, une catégorie, une adresse, dont seul le dernier segment compte, comme au classement) et par quelles racines. Une racine de plus de 3 lettres reconnaît les mots qui commencent par elle ; plus courte, elle doit être le mot entier.')]
#[IsReadOnly]
final class DictionaryTool extends AdminTool
{
    public function handle(Request $request, Dictionary $dictionary, DictionaryMatcher $matcher): Response
    {
        $data = $request->validate([
            'theme' => ['nullable', 'string', 'max:60'],
            'text' => ['nullable', 'string', 'max:1000'],
        ]);
        $words = $dictionary->themeWords();
        $exclusions = array_filter($dictionary->themeExclusions());
        if (($data['theme'] ?? null) !== null) {
            if (! $dictionary->hasTheme($data['theme'])) {
                return Response::error('Thème inconnu. Voir reference-data.');
            }
            $words = [$data['theme'] => $words[$data['theme']]];
            $exclusions = [$data['theme'] => $exclusions[$data['theme']] ?? []];
        }

        return $this->json([
            'themes' => $dictionary->themeLabels(),
            'words' => $words,
            'exclusions' => $exclusions,
            'matches' => ($data['text'] ?? null) === null ? null : $matcher->themes(self::asClassified($data['text'])),
        ]);
    }

    /**
     * Une adresse est lue comme au classement : seul son dernier segment compte (« mediacites.fr »
     * ne doit pas faire trouver la racine « media », que le classement ne voit jamais).
     */
    private static function asClassified(string $text): string
    {
        return preg_match('~^https?://~i', trim($text)) === 1 ? (new UrlSections)->slug(trim($text)) : $text;
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'theme' => $schema->string()->description('Identifiant d’un thème, pour n’avoir que ses racines.'),
            'text' => $schema->string()->description('Texte à essayer : thèmes reconnus et racines qui les déclenchent.'),
        ];
    }
}
