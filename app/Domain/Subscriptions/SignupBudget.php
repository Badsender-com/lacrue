<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;

/**
 * Garde-fous de l'instance entière sur l'inscription (T46), en plus de la limite par adresse IP :
 *
 * - un jeton de formulaire ne sert qu'à une inscription : un robot ne peut pas lire la page une
 *   fois puis envoyer des milliers d'adresses avec le même jeton ;
 * - un plafond d'inscriptions par heure et par jour, toutes IP confondues : un robot qui change
 *   d'adresse IP ne peut pas faire partir des milliers de lettres de bienvenue vers des tiers.
 *
 * Seules les inscriptions qui passent toutes les vérifications comptent : les envois de robots ne
 * peuvent pas épuiser le plafond. Le cache ne garde que des compteurs et l'empreinte des jetons
 * utilisés, aucune donnée personnelle.
 */
final readonly class SignupBudget
{
    public function __construct(
        private Cache $cache,
        private int $perHour,
        private int $perDay,
        private int $tokenTtlSeconds = 86400,
    ) {}

    /** Vrai si le jeton a déjà servi à une inscription. */
    public function tokenUsed(string $token): bool
    {
        return $this->cache->has($this->tokenKey($token));
    }

    /** Vrai si le plafond de l'heure ou du jour est atteint. */
    public function exhausted(int $now): bool
    {
        $full = $this->count($this->hourKey($now)) >= $this->perHour || $this->count($this->dayKey($now)) >= $this->perDay;
        if ($full && $this->cache->add('signup-budget:alerte:'.date('YmdH', $now), 1, 3600)) {
            // Une ligne par heure au plus, sans adresse : l'équipe la voit dans les journaux.
            Log::warning('Plafond global d’inscriptions atteint : nouvelles inscriptions refusées pour le moment.', ['per_hour' => $this->perHour, 'per_day' => $this->perDay]);
        }

        return $full;
    }

    /** Note une inscription acceptée : le jeton ne resservira plus, les compteurs avancent. */
    public function spend(string $token, int $now): void
    {
        $this->cache->put($this->tokenKey($token), 1, $this->tokenTtlSeconds);
        foreach ([[$this->hourKey($now), 3600], [$this->dayKey($now), 86400]] as [$key, $ttl]) {
            $this->cache->add($key, 0, $ttl);
            $this->cache->increment($key);
        }
    }

    private function count(string $key): int
    {
        $value = $this->cache->get($key, 0);

        return is_numeric($value) ? (int) $value : 0;
    }

    private function tokenKey(string $token): string
    {
        return 'signup-budget:jeton:'.hash('sha256', $token);
    }

    private function hourKey(int $now): string
    {
        return 'signup-budget:heure:'.date('YmdH', $now);
    }

    private function dayKey(int $now): string
    {
        return 'signup-budget:jour:'.date('Ymd', $now);
    }
}
