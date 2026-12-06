<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use InvalidArgumentException;

/**
 * Débuts de chemin d'adresse que la collecte ne reprend pas pour un flux (ADR 028) : « /en/ »
 * pour les traductions anglaises publiées dans le même flux, « /partenaires/ » pour une rubrique.
 *
 * Une simple comparaison de début de chaîne, jamais une expression régulière saisie par
 * l'équipe : rien à interpréter, aucun risque de motif qui s'emballe (ReDoS).
 */
final readonly class ExcludedPaths
{
    public const MAX_PATHS = 10;

    public const MAX_LENGTH = 100;

    /** Caractères permis : ceux d'un chemin d'adresse, sans espace, sans « ? » ni « # ». */
    private const ALLOWED = '~^/[a-z0-9._\~%\-/]*$~';

    /** @param  list<string>  $paths  débuts de chemin, en minuscules, chacun commençant par « / » */
    private function __construct(public array $paths) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * Depuis la saisie de l'administration ou du serveur MCP : une liste, ou un texte où les débuts
     * de chemin sont séparés par des virgules, des espaces ou des retours à la ligne.
     *
     * @param  string|array<mixed>|null  $input  chaque élément d'une liste doit être un texte
     *
     * @throws InvalidArgumentException avec un message à montrer à l'équipe
     */
    public static function fromInput(string|array|null $input): self
    {
        $values = is_array($input) ? $input : preg_split('/[\s,;]+/u', (string) $input);
        $paths = [];
        foreach ($values === false ? [] : $values as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException('Chaque début de chemin est un texte, par exemple « /en/ ».');
            }
            $path = mb_strtolower(trim($value));
            if ($path === '') {
                continue;
            }
            if (mb_strlen($path) > self::MAX_LENGTH) {
                throw new InvalidArgumentException('Un début de chemin fait '.self::MAX_LENGTH.' caractères au plus.');
            }
            if ($path === '/' || preg_match(self::ALLOWED, $path) !== 1) {
                throw new InvalidArgumentException("« {$path} » n’est pas un début de chemin : il commence par « / », comme « /en/ », sans adresse de site, sans espace, « ? » ni « # », et ne peut pas être « / » seul (tout le flux).");
            }
            $paths[$path] = true;
        }
        if (count($paths) > self::MAX_PATHS) {
            throw new InvalidArgumentException(self::MAX_PATHS.' débuts de chemin au plus par flux.');
        }

        return new self(array_keys($paths));
    }

    /**
     * Depuis la base : une valeur mal formée est ignorée plutôt que de bloquer la collecte.
     *
     * @param  array<mixed>|null  $stored
     */
    public static function fromStored(?array $stored): self
    {
        try {
            return self::fromInput(array_values(array_filter($stored ?? [], 'is_string')));
        } catch (InvalidArgumentException) {
            return self::none();
        }
    }

    public function isEmpty(): bool
    {
        return $this->paths === [];
    }

    /** L'adresse commence-t-elle, après le nom de domaine, par un de ces débuts de chemin ? */
    public function matches(string $url): bool
    {
        if ($this->paths === []) {
            return false;
        }
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return false;
        }
        $path = mb_strtolower($path);
        foreach ($this->paths as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string>|null null quand rien n'est exclu (colonne vide) */
    public function toStored(): ?array
    {
        return $this->paths === [] ? null : $this->paths;
    }
}
