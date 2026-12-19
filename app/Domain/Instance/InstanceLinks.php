<?php

declare(strict_types=1);

namespace App\Domain\Instance;

/**
 * Les adresses publiques de l'instance hors de son site : ses comptes sur les réseaux
 * (pied de page du site, programme de bienvenue de la lettre) et son code source.
 */
final class InstanceLinks
{
    /**
     * @param  array<string, string|null>  $social  nom du réseau => adresse du compte de l'instance
     */
    public function __construct(
        private readonly array $social = [],
        private readonly ?string $sourceUrl = null,
    ) {}

    public static function fromConfig(): self
    {
        $source = config('lacrue.source_url');

        return new self((array) config('lacrue.social', []), is_string($source) ? $source : null);
    }

    /**
     * Comptes renseignés, dans l'ordre de la configuration ; un réseau vide ou une adresse
     * qui n'est pas en https:// n'est pas gardé.
     *
     * @return list<array{name: string, url: string}>
     */
    public function social(): array
    {
        $links = [];
        foreach ($this->social as $name => $url) {
            if (is_string($url) && str_starts_with($url, 'https://')) {
                $links[] = ['name' => (string) $name, 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * Le code source du logiciel, avec le texte du lien (« sur GitHub ») d'après son
     * hébergeur quand on le reconnaît.
     *
     * @return array{label: string, url: string}|null
     */
    public function source(): ?array
    {
        if ($this->sourceUrl === null || ! str_starts_with($this->sourceUrl, 'https://')) {
            return null;
        }

        $host = (string) parse_url($this->sourceUrl, PHP_URL_HOST);
        $label = match (true) {
            $host === 'github.com' => 'sur GitHub',
            $host === 'gitlab.com' || str_starts_with($host, 'gitlab.') => 'sur GitLab',
            str_starts_with($host, 'codeberg.') => 'sur Codeberg',
            default => 'en ligne',
        };

        return ['label' => $label, 'url' => $this->sourceUrl];
    }

    /**
     * Adresse d'un fichier du dépôt (« data/dictionnaire.json ») sur la branche principale, quand
     * l'hébergeur du code est reconnu ; sinon null, et seul le lien vers le dépôt est donné.
     */
    public function sourceFile(string $path): ?string
    {
        $source = $this->source();
        if ($source === null) {
            return null;
        }
        $base = rtrim($source['url'], '/');
        $path = ltrim($path, '/');

        return match ($source['label']) {
            'sur GitHub' => "{$base}/blob/main/{$path}",
            'sur GitLab' => "{$base}/-/blob/main/{$path}",
            'sur Codeberg' => "{$base}/src/branch/main/{$path}",
            default => null,
        };
    }
}
