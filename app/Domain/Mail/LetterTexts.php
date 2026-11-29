<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Textes calculés de la lettre (T45a, docs/refonte-lettre/textes.md) : objet, préentête,
 * titre et sommaire d'après le cadre des écrits. Rien ne dépend du lecteur, seulement des
 * médias, des rubriques et des nombres de l'édition.
 */
final class LetterTexts
{
    private const MAX_TOPICS = 3;

    /** Rubriques nommées dans la phrase de sommaire ; les suivantes sont comptées (« et 10 autres »). */
    public const MAX_SUMMARY = 4;

    /** Longueur visée pour l'objet, lisible dans la liste des messages sur mobile. */
    public const SUBJECT_LENGTH = 50;

    /** Médias nommés dans l'objet, au plus ; les suivants sont comptés (« et 14 autres médias »). */
    private const MAX_SUBJECT_MEDIA = 3;

    /**
     * Titre 1 : « Le niveau monte : 16 médias à lire à la source », l'élan du titre d'accueil.
     * Il ne répète ni l'objet (les médias) ni le préentête (les rubriques).
     */
    public function title(int $media): string
    {
        if ($media === 0) {
            return 'Pas d’article aujourd’hui';
        }

        return $media > 1
            ? 'Le niveau monte : '.$media.' médias à lire à la source'
            : 'Le niveau monte : 1 média à lire à la source';
    }

    /**
     * Objet : « Mediapart, Narval et 14 autres médias ». Les noms arrivent déjà tirés au sort
     * (EditionViewFactory) ; on en garde autant que la longueur visée le permet, un au moins.
     * L'objet change ainsi d'une lettre à l'autre, et les messageries ne les regroupent pas.
     *
     * @param  list<string>  $mediaNames  noms des médias de la lettre, dans l'ordre du tirage
     */
    public function subject(array $mediaNames): string
    {
        $mediaNames = array_values(array_unique($mediaNames));
        if ($mediaNames === []) {
            return 'Pas d’article pour vos choix aujourd’hui';
        }
        $subject = $this->namedMedia($mediaNames, 1);
        for ($n = 2; $n <= min(self::MAX_SUBJECT_MEDIA, count($mediaNames)); $n++) {
            $longer = $this->namedMedia($mediaNames, $n);
            if (mb_strlen($longer) > self::SUBJECT_LENGTH) {
                break;
            }
            $subject = $longer;
        }

        return $subject;
    }

    /**
     * Préentête : « Écologie, social et local : 34 articles ».
     *
     * @param  list<string>  $labels  libellés des rubriques, dans l'ordre de la lettre
     */
    public function preheader(array $labels, int $articles): string
    {
        if ($labels === [] || $articles === 0) {
            return 'Aucun article ne correspond à vos choix parmi les publications des derniers jours';
        }

        return $this->topics($labels).' : '.$this->articleCount($articles);
    }

    /**
     * Préentête de la première lettre, dont l'objet porte déjà l'action.
     *
     * @param  list<string>  $labels
     */
    public function welcomePreheader(array $labels, int $articles, int $pendingDays): string
    {
        return $this->preheader($labels, $articles).'. Sans confirmation sous '.$pendingDays.' jours, nous effaçons votre adresse.';
    }

    /** Début de la phrase de sommaire ; les rubriques suivent, en liens, avec leur nombre entre parenthèses. */
    public function summaryLead(): string
    {
        return 'Bonjour, au sommaire :';
    }

    /**
     * Suite de la phrase de sommaire : « A (2), B (3), C (1), D (4) et 10 autres. ».
     * Les éléments sont déjà prêts à afficher (liens échappés dans le HTML, texte brut ailleurs).
     *
     * @param  list<string>  $parts  une entrée par rubrique, dans l'ordre de la lettre
     */
    public function summary(array $parts): string
    {
        if ($parts === []) {
            return '';
        }
        $shown = array_slice($parts, 0, self::MAX_SUMMARY);
        $rest = count($parts) - count($shown);
        if ($rest > 0) {
            return implode(', ', $shown).' et '.$rest.' '.($rest > 1 ? 'autres' : 'autre').'.';
        }
        $last = array_pop($shown);

        return ($shown === [] ? $last : implode(', ', $shown).' et '.$last).'.';
    }

    /**
     * « Local : Bretagne » se lit en deux temps : le libellé « Local », puis la région.
     *
     * @return array{kicker: ?string, name: string}
     */
    public function sectionParts(string $label): array
    {
        if (preg_match('/^Local\s*:\s*(.+)$/u', $label, $m) === 1) {
            return ['kicker' => 'Local', 'name' => $m[1]];
        }

        return ['kicker' => null, 'name' => $label];
    }

    public function articleCount(int $n): string
    {
        return $n.' '.($n > 1 ? 'articles' : 'article');
    }

    /** @param  list<string>  $names */
    private function namedMedia(array $names, int $shown): string
    {
        $rest = count($names) - $shown;
        $list = array_slice($names, 0, $shown);
        if ($rest > 0) {
            return implode(', ', $list).' et '.$rest.' '.($rest > 1 ? 'autres médias' : 'autre média');
        }
        if (count($list) === 1) {
            return $list[0];
        }
        $last = array_pop($list);

        return implode(', ', $list).' et '.$last;
    }

    /** @param  list<string>  $labels */
    private function topics(array $labels): string
    {
        $words = $this->shortWords($labels);
        if ($words === []) {
            return '';
        }
        $words[0] = mb_strtoupper(mb_substr($words[0], 0, 1)).mb_substr($words[0], 1);

        if (count($words) > self::MAX_TOPICS) {
            $rest = count($words) - self::MAX_TOPICS;

            return implode(', ', array_slice($words, 0, self::MAX_TOPICS)).' et '.$rest.' '.($rest > 1 ? 'autres' : 'autre');
        }
        if (count($words) === 1) {
            return $words[0];
        }
        $last = array_pop($words);

        return implode(', ', $words).' et '.$last;
    }

    /**
     * Le premier mot de chaque rubrique, « local » pour les régions, sans doublon, en minuscules.
     *
     * @param  list<string>  $labels
     * @return list<string>
     */
    private function shortWords(array $labels): array
    {
        $words = [];
        foreach ($labels as $label) {
            $word = str_starts_with($label, 'Local') ? 'local' : trim((string) preg_split('/,| et /u', $label)[0]);
            $word = mb_strtolower($word);
            if ($word !== '' && ! in_array($word, $words, true)) {
                $words[] = $word;
            }
        }

        return $words;
    }
}
