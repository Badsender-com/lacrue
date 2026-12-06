<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ContentFormat;

/**
 * Mots qui disent le format d'un article dans ses catégories et les rubriques de son adresse
 * (« Podcast », « /emissions/ », « Vidéos »). Jamais dans le titre : « émissions de CO2 »,
 * « la vidéo qui accuse » parlent d'autre chose.
 */
final class FormatWords
{
    private const PODCAST_WORDS = ['podcast', 'podcasts', 'emission', 'emissions', 'radio', 'balado', 'baladodiffusion'];

    private const VIDEO_WORDS = ['video', 'videos', 'documentaire video', 'web tv', 'webtv'];

    public function __construct(private readonly Normalizer $normalizer = new Normalizer) {}

    /** Podcast ou vidéo si un mot (entier) de la liste est dans le texte, podcast d'abord ; sinon null. */
    public function format(string $text): ?ContentFormat
    {
        $words = ' '.$this->normalizer->normalize($text).' ';
        foreach (self::PODCAST_WORDS as $word) {
            if (str_contains($words, " {$word} ")) {
                return ContentFormat::Podcast;
            }
        }
        foreach (self::VIDEO_WORDS as $word) {
            if (str_contains($words, " {$word} ")) {
                return ContentFormat::Video;
            }
        }

        return null;
    }
}
