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

    public function issue(DateTimeImmutable $now): string
    {
        $time = (string) $now->getTimestamp();

        return $time.'.'.$this->sign($time);
    }

    public function check(?string $token, DateTimeImmutable $now): FormTokenCheck
    {
        if ($token === null || preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $token, $m) !== 1) {
            return FormTokenCheck::Invalid;
        }
        if (! hash_equals($this->sign($m[1]), $m[2])) {
            return FormTokenCheck::Invalid;
        }

        $age = $now->getTimestamp() - (int) $m[1];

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
