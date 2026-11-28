<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Questions fréquentes de l'annuaire des médias (T44). Un seul texte pour la page et pour les
 * données structurées (FAQPage) : ce que lit un moteur est exactement ce que lit un visiteur.
 */
final class DirectoryQuestions
{
    public const BASTA_NAME = 'Portail des médias indépendants';

    public const BASTA_URL = 'https://portail.basta.media/a-propos#Comment-savoir-qu-un-media-est-independant';

    /**
     * Réponses en texte brut ; `links` associe un passage de la réponse à l'adresse de son lien.
     *
     * @return list<array{question: string, answer: string, links: array<string, string>}>
     */
    public static function all(): array
    {
        $contact = (string) config('lacrue.contact_email');
        $instance = (string) config('lacrue.instance_name');

        return [
            [
                'question' => 'Qu’est-ce qu’un média indépendant ?',
                'answer' => 'Nous reprenons les trois critères du '.self::BASTA_NAME.', animé par Basta! : un média indépendant « ne peut avoir d’intérêt économique majeur dans un autre secteur que la presse », il « tire l’essentiel de ses revenus de son audience » et doit « garantir l’indépendance de sa rédaction vis-à-vis de pressions extérieures ».',
                'links' => [self::BASTA_NAME => self::BASTA_URL],
            ],
            [
                'question' => 'Pourquoi des médias tenus par des bénévoles ?',
                'answer' => $instance.' veut faire lire ces médias bien au-delà de leurs lectrices et lecteurs habituels. Nous accueillons donc aussi des médias plus modestes : journaux de quartier, radios libres, sites tenus par des bénévoles, sites de publication ouverte où chacun peut proposer un article. Ils n’ont pas toujours une rédaction professionnelle, mais personne ne les possède pour servir d’autres intérêts. Tous regardent l’actualité depuis les luttes sociales, l’écologie, les libertés et la solidarité : des sujets peu traités ailleurs.',
                'links' => [],
            ],
            [
                'question' => 'Comment un média entre-t-il dans la liste ?',
                'answer' => 'La liste part d’un relevé public de médias indépendants francophones. Pour que ses articles soient repris dans la lettre, un média doit publier un flux RSS que nous pouvons lire, et publier encore. Les médias dont le flux manque ou ne se lit pas encore restent dans l’annuaire, avec la mention “Pas encore repris” : leur fiche explique ce qui manque.',
                'links' => [],
            ],
            [
                'question' => 'Comment proposer un média ?',
                'answer' => 'Écrivez-nous à '.$contact.' avec l’adresse de son site.',
                'links' => [$contact => 'mailto:'.$contact],
            ],
        ];
    }

    /**
     * Réponse en HTML échappé, avec ses liens.
     *
     * @param  array{question: string, answer: string, links: array<string, string>}  $item
     */
    public static function answerHtml(array $item): string
    {
        $html = e($item['answer']);
        foreach ($item['links'] as $text => $url) {
            $html = str_replace(e($text), '<a href="'.e($url).'">'.e($text).'</a>', $html);
        }

        return $html;
    }
}
