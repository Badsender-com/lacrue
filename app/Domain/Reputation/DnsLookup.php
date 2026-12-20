<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

/** Requête DNS de type A. Remplaçable dans les tests. */
class DnsLookup
{
    /** @return list<string>|null adresses, [] si le nom n'existe pas, null si la requête a échoué */
    public function a(string $name): ?array
    {
        $records = @dns_get_record($name, DNS_A);
        if ($records === false) {
            return null;
        }

        return array_values(array_filter(array_map(static fn (array $r): mixed => $r['ip'] ?? null, $records), 'is_string'));
    }
}
