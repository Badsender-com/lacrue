<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Classification\Normalizer;

/**
 * Un article republié après correction : le média a changé son titre, et avec lui son adresse et son
 * guid (Blast : « Cher Robert Mesnard » devenu « Cher Robert Ménard »). Sans rapprochement, le même
 * article arrive deux fois chez les lecteurs.
 *
 * Même média, même flux, même date de publication à la seconde, et des titres presque identiques
 * une fois normalisés (accents, casse, ponctuation), qui portent les mêmes nombres : « épisode 2 »
 * et « épisode 3 » d'une série publiés ensemble sont deux articles. Calcul pur.
 */
final class CorrectedArticle
{
    /** Ressemblance minimale des titres normalisés, en pourcentage (similar_text). */
    public const MIN_SIMILARITY = 80;

    /** En dessous de cette longueur, deux titres courts se ressemblent trop facilement. */
    private const MIN_LENGTH = 12;

    /** Titres coupés avant comparaison : similar_text est quadratique, et les titres viennent de flux tiers. */
    private const MAX_LENGTH = 300;

    public function __construct(private readonly Normalizer $normalizer = new Normalizer) {}

    public function sameArticle(string $oldTitle, string $newTitle): bool
    {
        $old = mb_substr($this->normalizer->normalize($oldTitle), 0, self::MAX_LENGTH);
        $new = mb_substr($this->normalizer->normalize($newTitle), 0, self::MAX_LENGTH);
        if ($this->numbers($old) !== $this->numbers($new)) {
            return false;
        }
        if (mb_strlen($old) < self::MIN_LENGTH || mb_strlen($new) < self::MIN_LENGTH) {
            return $old === $new && $old !== '';
        }
        similar_text($old, $new, $percent);

        return $percent >= self::MIN_SIMILARITY;
    }

    /** @return list<string> */
    private function numbers(string $text): array
    {
        preg_match_all('/\d+/', $text, $matches);

        return $matches[0];
    }
}
