<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ContentFormat;

/**
 * Mots qui disent le format d'un article dans ses catégories et les rubriques de son adresse
 * (« Podcast », « /videos/ »). Jamais dans le titre : « émissions de CO2 », « la vidéo qui
 * accuse » parlent d'autre chose. « Émission » n'en fait pas partie : chez une radio c'est du son,
 * chez une web TV de la vidéo (QG, Blast) ; le format vient alors du fichier joint ou du flux.
 */
final class FormatWords
{
    /** « Sur les ondes » : le mot-clé des émissions de radio des sites du réseau Mutu. */
    private const PODCAST_WORDS = ['podcast', 'podcasts', 'radio', 'balado', 'baladodiffusion', 'sur les ondes'];

    private const VIDEO_WORDS = ['video', 'videos', 'documentaire video', 'web tv', 'webtv'];

    /**
     * Sujets qui contiennent un mot de format sans en être un : un article sur un jeu vidéo, sur
     * Radio France ou la recommandation d'un DVD est un article. Retirés du texte avant la
     * comparaison ; « Jeu » puis « Vidéo » (deux catégories voisines) se lisent aussi « jeu vidéo ».
     */
    private const SUBJECTS = '/\\b(jeux? videos?|video games?|radio france|dvds?( videos?)?)\\b/';

    /** Marqueur entre crochets dans le titre, que certains médias ajoutent à leurs émissions : « … [Podcast] ». */
    private const TITLE_MARKER = '/\\[\\s*(podcast|balado|vid[ée]o)\\s*\\]/iu';

    public function __construct(private readonly Normalizer $normalizer = new Normalizer) {}

    /** Podcast ou vidéo si un mot (entier) de la liste est dans le texte, podcast d'abord ; sinon null. */
    public function format(string $text): ?ContentFormat
    {
        $words = ' '.preg_replace(self::SUBJECTS, ' ', $this->normalizer->normalize($text)).' ';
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

    /**
     * Format annoncé par un marqueur entre crochets dans le titre (« Entretien avec… [Podcast] »).
     * Seul le marqueur compte : le reste du titre n'est jamais lu pour le format.
     */
    public function titleMarker(string $title): ?ContentFormat
    {
        if (preg_match(self::TITLE_MARKER, $title, $m) !== 1) {
            return null;
        }

        return in_array(mb_strtolower($m[1]), ['podcast', 'balado'], true) ? ContentFormat::Podcast : ContentFormat::Video;
    }
}
