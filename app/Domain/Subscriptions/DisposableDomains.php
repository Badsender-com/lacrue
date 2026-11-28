<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

/**
 * Domaines d'adresses jetables (T19), lus dans une liste locale (data/domaines-jetables.txt) :
 * aucun service externe. Un sous-domaine d'un domaine de la liste est jetable aussi.
 */
final readonly class DisposableDomains
{
    /** @param  array<string, true>  $domains */
    private function __construct(private array $domains) {}

    /** @param  iterable<string>  $lines */
    public static function fromLines(iterable $lines): self
    {
        $domains = [];
        foreach ($lines as $line) {
            $line = strtolower(trim($line));
            if ($line !== '' && ! str_starts_with($line, '#')) {
                $domains[$line] = true;
            }
        }

        return new self($domains);
    }

    public static function fromFile(string $path): self
    {
        return self::fromLines(is_file($path) ? (array) file($path, FILE_IGNORE_NEW_LINES) : []);
    }

    public function isDisposable(string $email): bool
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }

        $domain = strtolower(substr($email, $at + 1));
        while ($domain !== '') {
            if (isset($this->domains[$domain])) {
                return true;
            }
            $dot = strpos($domain, '.');
            $domain = $dot === false ? '' : substr($domain, $dot + 1);
        }

        return false;
    }
}
