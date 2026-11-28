<?php

declare(strict_types=1);

namespace App\Enums;

/** Où en est l'intervalle de lecture d'un flux, d'après sa dernière lecture (T40, ADR 021). */
enum FetchPace: string
{
    case Loss = 'loss';       // tous les articles lus étaient nouveaux : on a pu en manquer, lecture rapprochée
    case Busy = 'busy';       // le flux publie plus que son intervalle ne le permet : lecture rapprochée
    case Steady = 'steady';   // l'intervalle suit le rythme du flux
    case Calm = 'calm';       // le flux publie peu : lecture espacée d'un palier à la fois

    public function label(): string
    {
        return match ($this) {
            self::Loss => 'Articles peut-être manqués : lecture rapprochée',
            self::Busy => 'Publie beaucoup : lecture rapprochée',
            self::Steady => 'Rythme suivi',
            self::Calm => 'Publie peu : lecture espacée',
        };
    }
}
