<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Programme de bienvenue (roadmap, textes n° 55 à 58) : les premières lettres planifiées après
 * la confirmation portent chacune un encart, dans un ordre fixe. L'étape dépend seulement du
 * nombre d'encarts déjà envoyés, jamais de ce que le lecteur a ouvert ou cliqué ; elle ne change
 * rien à la sélection des articles. « Vous lisez toujours ? » passe avant : la lettre qui le porte
 * n'a pas d'encart et l'étape attend la lettre suivante. Le programme ne se passe pas.
 */
final class WelcomeProgram
{
    public const DIRECTORY = 'directory';

    public const SHARE = 'share';

    public const SOCIAL = 'social';

    public const MEDIA = 'media';

    /**
     * @param  array<string, string|null>  $social  nom du réseau => adresse du compte de l'instance
     */
    public function __construct(private readonly array $social = []) {}

    public static function fromConfig(): self
    {
        return new self((array) config('lacrue.social', []));
    }

    /**
     * Étapes dans l'ordre ; celle des réseaux disparaît si l'instance n'a aucun compte configuré.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return $this->socialLinks() === []
            ? [self::DIRECTORY, self::SHARE, self::MEDIA]
            : [self::DIRECTORY, self::SHARE, self::SOCIAL, self::MEDIA];
    }

    /** Étape de la prochaine lettre, ou null : programme terminé, ou lettre qui pose « Vous lisez toujours ? ». */
    public function keyFor(int $shown, bool $asksReconfirmation): ?string
    {
        if ($asksReconfirmation || $shown < 0) {
            return null;
        }

        return $this->keys()[$shown] ?? null;
    }

    /**
     * L'encart de la prochaine lettre d'un abonné qui en a déjà reçu $shown.
     *
     * @param  int  $mediaCount  médias repris par l'instance, comme sur l'accueil
     */
    public function stepFor(int $shown, bool $asksReconfirmation, int $mediaCount, EditionUrls $urls, ?string $shareMailto, string $instanceName): ?WelcomeStep
    {
        return match ($this->keyFor($shown, $asksReconfirmation)) {
            self::DIRECTORY => new WelcomeStep(
                key: self::DIRECTORY,
                rank: $shown,
                label: 'L’annuaire des médias',
                title: 'Découvrez les '.$mediaCount.' médias de '.$instanceName,
                text: 'Votre lettre puise chaque jour dans les contenus qu’ils produisent. L’annuaire les présente un par un : ce qu’ils couvrent, et comment les suivre directement par leur infolettre, leur flux RSS ou leurs réseaux.',
                actionLabel: 'Parcourir l’annuaire',
                actionUrl: $urls->media,
            ),
            self::SHARE => new WelcomeStep(
                key: self::SHARE,
                rank: $shown,
                label: 'Partager',
                title: 'Participez à la montée du niveau',
                text: $instanceName.' n’a ni publicité ni algorithme pour se faire connaître. Chaque lecteur de plus, ce sont des visites de plus pour les médias indépendants. Alors aidez-nous à faire monter le niveau.',
                actionLabel: $shareMailto === null ? null : 'Partager '.$instanceName.' par email',
                actionUrl: $shareMailto,
            ),
            self::SOCIAL => new WelcomeStep(
                key: self::SOCIAL,
                rank: $shown,
                label: 'Les réseaux',
                title: 'Faites monter la crue sur les réseaux',
                text: 'Suivre '.$instanceName.', aimer, commenter et partager ses publications : chaque geste la montre à plus de monde, et envoie plus de lecteurs aux médias indépendants. Alors suivez-nous sur les réseaux.',
                links: $this->socialLinks(),
            ),
            self::MEDIA => new WelcomeStep(
                key: self::MEDIA,
                rank: $shown,
                label: 'Vos réglages',
                title: 'Affinez votre lettre, média par média',
                text: 'Pour chaque média, choisissez d’en voir plus, autant ou plus du tout. Réglez-les tous dans vos préférences, ou un par un avec le lien “Plus ou moins de ce média”, sous chaque article.',
                actionLabel: 'Régler mes médias',
                actionUrl: $urls->preferences.'#media-title',
            ),
            default => null,
        };
    }

    /** @return list<array{name: string, url: string}> */
    private function socialLinks(): array
    {
        $links = [];
        foreach ($this->social as $name => $url) {
            if (is_string($url) && str_starts_with($url, 'https://')) {
                $links[] = ['name' => (string) $name, 'url' => $url];
            }
        }

        return $links;
    }
}
