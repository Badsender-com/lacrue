<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

enum DiagnosticLevel: string
{
    case Good = 'good';           // rien à faire
    case Improve = 'improve';     // le média est repris, mais la lettre serait meilleure
    case Blocking = 'blocking';   // empêche de reprendre le média
    case Info = 'info';           // à savoir, sans jugement (ou pas encore observé)

    public function rank(): int
    {
        return match ($this) {
            self::Blocking => 0,
            self::Improve => 1,
            self::Info => 2,
            self::Good => 3,
        };
    }
}
