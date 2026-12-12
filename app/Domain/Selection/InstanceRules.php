<?php

declare(strict_types=1);

namespace App\Domain\Selection;

/**
 * Ce qui tient un article hors de toutes les lettres de l'instance, avant tout réglage du lecteur
 * (ADR 026 et 027) : la même règle pour tous, qui ne dépend jamais du lecteur.
 *
 * - langue : seulement les langues de l'instance (le français pour La Crue), ou une langue inconnue ;
 * - contenu sponsorisé, repéré par les mots du dictionnaire ;
 * - catégorie mise hors sélection par l'équipe (appels aux dons d'un média, par exemple).
 */
final readonly class InstanceRules
{
    /** @param  list<string>  $languages  codes de langue acceptés (« fr ») ; vide : toutes les langues */
    public function __construct(public array $languages = ['fr']) {}

    public static function fromConfig(): self
    {
        $languages = [];
        foreach ((array) config('lacrue.selection.languages', ['fr']) as $code) {
            $code = strtolower(trim((string) $code));
            if ($code !== '' && ! in_array($code, $languages, true)) {
                $languages[] = $code;
            }
        }

        return new self($languages);
    }

    public function admits(?string $language, bool $isSponsored, bool $inExcludedCategory, bool $isWire = false): bool
    {
        return ! $isSponsored && ! $inExcludedCategory && ! $isWire && $this->admitsLanguage($language);
    }

    /** Une langue inconnue passe : on ne devine jamais la langue d'un texte. */
    public function admitsLanguage(?string $language): bool
    {
        return $language === null || $this->languages === [] || in_array($language, $this->languages, true);
    }
}
