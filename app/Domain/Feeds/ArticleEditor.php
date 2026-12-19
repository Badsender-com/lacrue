<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Admin\AdminJournal;
use App\Models\Article;
use Illuminate\Validation\ValidationException;

/**
 * Corrections d'un article à la main par l'équipe, notées au journal (ADR 044, 045).
 *
 * - Langue : un article anglais dans un flux français sans marqueur (The Conversation). La collecte
 *   ne revient pas sur la langue d'un article déjà connu : la correction reste.
 * - Retrait : un article en double ou devenu introuvable (404) sort des lettres. La ligne est gardée,
 *   pour que la collecte ne le reprenne pas tant qu'il reste dans le flux.
 */
final class ArticleEditor
{
    public const REASON_MAX = 200;

    public function __construct(private readonly AdminJournal $journal) {}

    /** @param  ?string  $language  code sur deux lettres ; null : langue inconnue (l'article passe) */
    public function setLanguage(Article $article, ?string $language): Article
    {
        $before = ['language' => $article->language];
        $article->language = FeedEditor::language($language);
        $article->save();
        $this->record('article.language', $article, $before, ['language' => $article->language]);

        return $article;
    }

    /** Sort l'article des lettres et des comptes publics ; la raison reste interne. */
    public function withdraw(Article $article, string $reason): Article
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX) {
            throw ValidationException::withMessages(['reason' => 'Donnez la raison du retrait, en '.self::REASON_MAX.' caractères au plus.']);
        }
        $before = self::state($article);
        $article->forceFill(['withdrawn_at' => $article->withdrawn_at ?? now(), 'withdrawn_reason' => $reason])->save();
        $this->record('article.withdraw', $article, $before, self::state($article));

        return $article;
    }

    public function restore(Article $article): Article
    {
        $before = self::state($article);
        $article->forceFill(['withdrawn_at' => null, 'withdrawn_reason' => null])->save();
        $this->record('article.restore', $article, $before, self::state($article));

        return $article;
    }

    /** @return array{withdrawn: bool, withdrawn_reason: ?string} */
    private static function state(Article $article): array
    {
        return ['withdrawn' => $article->withdrawn_at !== null, 'withdrawn_reason' => $article->withdrawn_reason];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(string $action, Article $article, array $before, array $after): void
    {
        $this->journal->record($action, 'article', $article->id, mb_substr($article->title, 0, 200), $before, $after);
    }
}
