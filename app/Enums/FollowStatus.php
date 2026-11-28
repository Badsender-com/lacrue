<?php

declare(strict_types=1);

namespace App\Enums;

/** Suivi d'un média par l'instance (T30). */
enum FollowStatus: string
{
    case Included = 'included';   // repris dans les lettres
    case ToFollow = 'to_follow';  // on aimerait le reprendre : flux absent, cassé, vide ou muet
    case Excluded = 'excluded';   // écarté par l'équipe, avec une raison

    public function label(): string
    {
        return match ($this) {
            self::Included => 'Repris',
            self::ToFollow => 'À suivre',
            self::Excluded => 'Écarté',
        };
    }
}
