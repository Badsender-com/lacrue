<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

/** Interroge chaque liste pour un domaine et ses parents (T37). */
final readonly class DomainChecker
{
    /** @param  list<ReputationList>  $lists */
    public function __construct(private DnsLookup $dns, private array $lists) {}

    public static function fromConfig(DnsLookup $dns): self
    {
        $names = (array) config('lacrue.reputation.lists', []);

        return new self($dns, array_values(array_map(
            static fn (mixed $n): ReputationList => ReputationList::named((string) $n),
            array_filter($names, static fn (mixed $n): bool => is_string($n) && isset(ReputationList::ZONES[$n])),
        )));
    }

    public function enabled(): bool
    {
        return $this->lists !== [];
    }

    public function check(string $domain): DomainVerdict
    {
        $listedOn = [];
        $unknown = [];
        foreach ($this->lists as $list) {
            foreach (DomainNames::candidates($domain) as $name) {
                $answer = $list->interpret($this->dns->a($list->query($name)));
                if ($answer === ListAnswer::Listed) {
                    $listedOn[] = $list->name;
                    break;
                }
                if ($answer === ListAnswer::Unknown) {
                    $unknown[] = $list->name;
                }
            }
        }

        $listedOn = array_values(array_unique($listedOn));

        return new DomainVerdict($listedOn, array_values(array_diff(array_unique($unknown), $listedOn)));
    }
}
