<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Enums\PaywallStatus;

/**
 * Filtres de la liste publique des médias, lus dans l'adresse (GET, sans session ni cookie).
 * Seules les valeurs connues sont gardées ; le reste est ignoré.
 *
 * Plusieurs thèmes, formats ou organisations : un média passe s'il en a au moins un. Les autres filtres s'ajoutent.
 */
final readonly class DirectoryFilters
{
    public const SCOPES = ['all', 'national', 'local'];

    /**
     * @param  list<string>  $themes
     * @param  list<string>  $formats
     * @param  list<string>  $organizations
     */
    public function __construct(
        public string $query = '',
        public array $themes = [],
        public array $formats = [],
        public string $scope = 'all',
        public ?string $region = null,
        public bool $newsletter = false,
        public bool $free = false,
        public bool $notYet = false,
        public bool $rss = false,
        public bool $mastodon = false,
        public array $organizations = [],
    ) {}

    /**
     * @param  array<string, mixed>  $input  paramètres de l'adresse
     * @param  list<string>  $themes  thèmes connus
     * @param  list<string>  $formats  formats connus
     * @param  list<string>  $regions  régions connues
     * @param  list<string>  $organizations  organisations connues (slugs)
     */
    public static function fromInput(array $input, array $themes, array $formats, array $regions, array $organizations = []): self
    {
        $list = static function (mixed $value, array $known): array {
            $values = is_array($value) ? $value : [$value];

            return array_values(array_intersect($known, array_filter($values, 'is_string')));
        };
        $flag = static fn (mixed $value): bool => $value === '1';

        $query = is_string($input['q'] ?? null) ? trim(mb_substr($input['q'], 0, 100)) : '';
        $region = is_string($input['region'] ?? null) && in_array($input['region'], $regions, true) ? $input['region'] : null;
        $scope = is_string($input['scope'] ?? null) && in_array($input['scope'], self::SCOPES, true) ? $input['scope'] : 'all';

        return new self(
            query: $query,
            themes: $list($input['theme'] ?? [], $themes),
            formats: $list($input['format'] ?? [], $formats),
            scope: $region !== null ? 'local' : $scope,
            region: $region,
            newsletter: $flag($input['newsletter'] ?? null),
            free: $flag($input['free'] ?? null),
            notYet: $flag($input['not_yet'] ?? null),
            rss: $flag($input['rss'] ?? null),
            mastodon: $flag($input['mastodon'] ?? null),
            organizations: $list($input['organization'] ?? [], $organizations),
        );
    }

    public function matches(DirectoryEntry $entry): bool
    {
        return ($entry->included || $this->notYet)
            && ($this->query === '' || str_contains($entry->searchKey(), DirectoryEntry::fold($this->query)))
            && ($this->themes === [] || array_intersect($this->themes, array_keys($entry->themes)) !== [])
            && ($this->formats === [] || array_intersect($this->formats, array_keys($entry->formats)) !== [])
            && ($this->organizations === [] || array_intersect($this->organizations, array_keys($entry->organizations)) !== [])
            && match ($this->scope) {
                'national' => $entry->region === null,
                'local' => $entry->region !== null && ($this->region === null || $entry->region === $this->region),
                default => true,
            }
        && (! $this->newsletter || $entry->hasNewsletter)
        && (! $this->rss || $entry->hasFeed())
        && (! $this->mastodon || $entry->mastodonUrl !== null)
        && (! $this->free || $entry->paywall !== PaywallStatus::Paid);
    }

    /** Nombre de filtres choisis, hors recherche et hors « pas encore repris ». */
    public function activeCount(): int
    {
        return count($this->themes) + count($this->formats) + count($this->organizations)
            + ($this->scope !== 'all' ? 1 : 0)
            + ($this->newsletter ? 1 : 0) + ($this->free ? 1 : 0)
            + ($this->rss ? 1 : 0) + ($this->mastodon ? 1 : 0);
    }

    public function isEmpty(): bool
    {
        return $this->query === '' && $this->activeCount() === 0 && ! $this->notYet;
    }
}
