<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Un encart du programme de bienvenue : il remplace le titre 1 de la lettre. Le rang est le
 * nombre d'encarts déjà envoyés à l'abonné quand la lettre est composée ; l'envoi le fait avancer.
 */
final readonly class WelcomeStep
{
    /**
     * @param  list<array{name: string, url: string}>  $links  liens simples, sans paramètre de suivi
     */
    public function __construct(
        public string $key,
        public int $rank,
        public string $label,
        public string $title,
        public string $text,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
        public array $links = [],
    ) {}
}
