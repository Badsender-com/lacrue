<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Network\HostResolver;

/** Résolveur de test : une adresse publique par défaut, ou celles données pour un hôte. */
final class FakeHostResolver extends HostResolver
{
    /** @param  array<string, list<string>>  $map */
    public function __construct(public array $map = []) {}

    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        return $this->map[$host] ?? ['93.184.215.14'];
    }
}
