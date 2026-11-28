<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use InvalidArgumentException;

/**
 * Un nombre publié dans le rapport aux médias (T38) : exact à partir du seuil, « moins de N »
 * en dessous, zéro compris. Afficher « aucun » à part dirait qu'au moins une personne a cliqué
 * dès que la case passe de « aucun » à « moins de N » : un petit média qui connaît un de ses
 * lecteurs pourrait le reconnaître. La valeur exacte n'est pas exposée : seul le texte sort.
 */
final class MaskedCount
{
    private readonly int $value;

    private readonly int $threshold;

    public function __construct(int $value, int $threshold)
    {
        if ($value < 0) {
            throw new InvalidArgumentException('Un compteur ne peut pas être négatif.');
        }
        $this->value = $value;
        $this->threshold = max(1, $threshold);
    }

    public function isShown(): bool
    {
        return $this->threshold === 1 || $this->value >= $this->threshold; // seuil 1 : tout est montré
    }

    /** « 1 234 » (espace fine insécable) ou « moins de 10 ». */
    public function text(): string
    {
        return $this->isShown()
            ? number_format($this->value, 0, ',', "\u{202F}")
            : 'moins de '.$this->threshold;
    }
}
