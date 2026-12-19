<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Admin\AdminJournal;
use App\Models\Article;

/**
 * Langue d'un article corrigée à la main (ADR 044) : un article anglais dans un flux français sans
 * marqueur de langue (The Conversation, Visionscarto). La collecte ne revient pas sur la langue d'un
 * article déjà connu : la correction reste.
 */
final class ArticleLanguageEditor
{
    public function __construct(private readonly AdminJournal $journal) {}

    /** @param  ?string  $language  code sur deux lettres ; null : langue inconnue (l'article passe) */
    public function set(Article $article, ?string $language): Article
    {
        $before = ['language' => $article->language];
        $article->language = FeedEditor::language($language);
        $article->save();
        $this->journal->record('article.language', 'article', $article->id, mb_substr($article->title, 0, 200), $before, ['language' => $article->language]);

        return $article;
    }
}
