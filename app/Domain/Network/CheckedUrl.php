<?php

declare(strict_types=1);

namespace App\Domain\Network;

/** Une adresse acceptée par le garde-fou, avec l'IP à épingler pour la connexion. */
final readonly class CheckedUrl
{
    public function __construct(
        public string $url,
        public string $host,
        public int $port,
        public string $ip,
    ) {}

    /** Valeur pour CURLOPT_RESOLVE : la connexion se fait à l'IP vérifiée, pas à une nouvelle résolution. */
    public function curlResolve(): string
    {
        $ip = str_contains($this->ip, ':') ? "[{$this->ip}]" : $this->ip;

        return "{$this->host}:{$this->port}:{$ip}";
    }
}
