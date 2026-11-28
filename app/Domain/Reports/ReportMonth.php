<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Un mois civil du rapport aux médias (T38), dans le fuseau de l'instance. Les compteurs de clics
 * sont déjà datés du jour local (ClickCounter) ; une lettre est rangée dans le mois local de son
 * heure prévue. PHP simple, sans le cadre.
 */
final class ReportMonth
{
    private const LABELS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    private function __construct(public readonly int $year, public readonly int $month) {}

    public static function of(int $year, int $month): self
    {
        if ($year < 1970 || $year > 9999 || $month < 1 || $month > 12) {
            throw new InvalidArgumentException("Mois invalide : {$year}-{$month}");
        }

        return new self($year, $month);
    }

    /** « 2026-11 » */
    public static function fromKey(string $key): self
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $key, $m) !== 1) {
            throw new InvalidArgumentException("Mois mal formé : {$key}");
        }

        return self::of((int) $m[1], (int) $m[2]);
    }

    /** Un jour local déjà calculé (« 2026-11-30 ») ; refuse un jour qui n'existe pas (« 2027-02-29 »). */
    public static function fromDate(string $date): self
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException("Jour mal formé : {$date}");
        }

        return self::of((int) $parsed->format('Y'), (int) $parsed->format('n'));
    }

    /** Le mois local d'un instant (stocké en UTC) : 31 janvier 23 h 30 UTC, c'est déjà février à Paris. */
    public static function fromInstant(DateTimeInterface $instant, string $timezone): self
    {
        $local = DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone($timezone));

        return self::of((int) $local->format('Y'), (int) $local->format('n'));
    }

    public function key(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    public function days(): int
    {
        return (int) (new DateTimeImmutable($this->firstDay()))->format('t');
    }

    public function firstDay(): string
    {
        return $this->key().'-01';
    }

    public function lastDay(): string
    {
        return $this->key().'-'.sprintf('%02d', $this->days());
    }

    public function previous(): self
    {
        return $this->month === 1 ? self::of($this->year - 1, 12) : self::of($this->year, $this->month - 1);
    }

    public function next(): self
    {
        return $this->month === 12 ? self::of($this->year + 1, 1) : self::of($this->year, $this->month + 1);
    }

    public function compare(self $other): int
    {
        return [$this->year, $this->month] <=> [$other->year, $other->month];
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    /** « novembre 2026 » */
    public function label(): string
    {
        return self::LABELS[$this->month].' '.$this->year;
    }
}
