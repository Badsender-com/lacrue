<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Résultat interne de la vérification d'indépendance d'un média (revue de fiche). Jamais publié :
 * ni fiche publique, ni annuaire, ni export. Null : pas encore vérifié.
 */
enum IndependenceStatus: string
{
    case Ok = 'ok';         // rien à signaler
    case Watch = 'watch';   // à surveiller
    case Alert = 'alert';   // alerte, à discuter dans l'équipe

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Rien à signaler',
            self::Watch => 'À surveiller',
            self::Alert => 'Alerte',
        };
    }
}
