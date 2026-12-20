<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

final readonly class DomainVerdict
{
    /**
     * @param  list<string>  $listedOn  listes qui inscrivent le domaine
     * @param  list<string>  $unknown  listes qui n'ont pas pu répondre
     */
    public function __construct(public array $listedOn, public array $unknown) {}

    public function complete(): bool
    {
        return $this->unknown === [];
    }
}
