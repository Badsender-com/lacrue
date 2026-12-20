<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

use InvalidArgumentException;

/**
 * Une liste de réputation de domaines interrogée par DNS (T37, ADR 047) : on demande l'adresse
 * de « domaine.zone » ; aucune réponse veut dire « pas inscrit ». Chaque liste a ses propres codes,
 * dont certains disent seulement que la requête a été refusée : ceux-là ne valent jamais inscription.
 */
final readonly class ReputationList
{
    /** Listes connues et leur zone. */
    public const ZONES = [
        'spamhaus-dbl' => 'dbl.spamhaus.org',
        'surbl' => 'multi.surbl.org',
        'uribl' => 'multi.uribl.com',
    ];

    /** Noms affichés sur « La règle ». */
    public const LABELS = [
        'spamhaus-dbl' => 'Spamhaus DBL',
        'surbl' => 'SURBL',
        'uribl' => 'URIBL',
    ];

    public function __construct(public string $name, public string $zone) {}

    public static function named(string $name): self
    {
        $zone = self::ZONES[$name] ?? throw new InvalidArgumentException("Liste de réputation inconnue : {$name}");

        return new self($name, $zone);
    }

    public function query(string $domain): string
    {
        return $domain.'.'.$this->zone;
    }

    /**
     * @param  list<string>|null  $ips  adresses renvoyées, [] si le nom n'existe pas, null si le DNS a échoué
     */
    public function interpret(?array $ips): ListAnswer
    {
        if ($ips === null) {
            return ListAnswer::Unknown;
        }
        if ($ips === []) {
            return ListAnswer::Clean;
        }

        $listed = false;
        foreach ($ips as $ip) {
            $answer = $this->code($ip);
            if ($answer === ListAnswer::Unknown) {
                return ListAnswer::Unknown;
            }
            $listed = $listed || $answer === ListAnswer::Listed;
        }

        return $listed ? ListAnswer::Listed : ListAnswer::Clean;
    }

    private function code(string $ip): ListAnswer
    {
        // Toute réponse hors de 127.0.0.0/8 vient d'un résolveur qui réécrit les réponses.
        if (preg_match('/^127\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/', $ip, $m) !== 1) {
            return ListAnswer::Unknown;
        }
        [$b, $c, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        return match ($this->name) {
            // 127.0.1.2 à 127.0.1.106 : spam, hameçonnage, logiciel malveillant, domaine légitime détourné.
            // 127.0.1.255 et 127.255.255.x : requête refusée (résolveur public, quota, adresse IP).
            'spamhaus-dbl' => $b === 0 && $c === 1 && $d >= 2 && $d < 255 ? ListAnswer::Listed : ListAnswer::Unknown,
            // Masque de bits ; 127.0.0.1 : requête refusée.
            'surbl' => $b === 0 && $c === 0 && $d > 1 ? ListAnswer::Listed : ListAnswer::Unknown,
            // Masque : 2 noire, 4 grise (expéditeurs en masse, pas du spam : ignorée), 8 rouge ; 127.0.0.1 : refusée.
            'uribl' => match (true) {
                $b !== 0 || $c !== 0 || $d <= 1 => ListAnswer::Unknown,
                ($d & (2 | 8)) !== 0 => ListAnswer::Listed,
                default => ListAnswer::Clean,
            },
            default => ListAnswer::Unknown,
        };
    }
}
