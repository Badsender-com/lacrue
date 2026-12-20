<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use DateTimeImmutable;

/**
 * Jeton glissé dans un formulaire public (T19) : l'heure d'affichage, signée. Il permet de
 * mesurer le temps de remplissage sans session ni cookie (ADR 009) : un robot envoie le
 * formulaire en moins de quelques secondes. Ce n'est pas un secret d'authentification.
 */
final readonly class FormToken
{
    public function __construct(
        private string $key,
        private int $minSeconds = 3,
        private int $maxSeconds = 86400,
    ) {}

    /**
     * « heure.aléa.signature » : l'aléa rend chaque jeton unique, même pour deux pages affichées
     * dans la même seconde (le jeton d'inscription ne sert qu'une fois, T46).
     */
    public function issue(DateTimeImmutable $now): string
    {
        $payload = $now->getTimestamp().'.'.bin2hex(random_bytes(8));

        return $payload.'.'.$this->sign($payload);
    }

    public function check(?string $token, DateTimeImmutable $now): FormTokenCheck
    {
        // Sans aléa : jetons émis avant T46, encore acceptés pendant leur durée de vie.
        if ($token === null || preg_match('/^((\d{1,12})(?:\.[0-9a-f]{16})?)\.([0-9a-f]{64})$/', $token, $m) !== 1) {
            return FormTokenCheck::Invalid;
        }
        if (! hash_equals($this->sign($m[1]), $m[3])) {
            return FormTokenCheck::Invalid;
        }

        $age = $now->getTimestamp() - (int) $m[2];

        return match (true) {
            $age < 0 => FormTokenCheck::Invalid,
            $age < $this->minSeconds => FormTokenCheck::TooFast,
            $age > $this->maxSeconds => FormTokenCheck::Expired,
            default => FormTokenCheck::Valid,
        };
    }

    private function sign(string $time): string
    {
        return hash_hmac('sha256', 'lacrue-form|'.$time, $this->key);
    }
}
