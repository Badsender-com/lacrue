<?php

declare(strict_types=1);

namespace App\Domain\Images;

use RuntimeException;

/**
 * Une image qui n'est pas copiée : adresse refusée, serveur injoignable, fichier trop gros, pas une
 * image acceptée… Le message est montrable tel quel (administration, journal de la commande).
 * $hostUnreachable : le serveur ne répond pas ; les autres images du même hôte sont laissées pour
 * la passe suivante, pour qu'un média lent ne retienne pas les autres.
 */
final class ImageCopyFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $hostUnreachable = false)
    {
        parent::__construct($message);
    }
}
