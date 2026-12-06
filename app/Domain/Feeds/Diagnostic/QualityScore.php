<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

/**
 * Score de qualité d'un flux pour la reprise, sur 100 (T33), sans base de données.
 *
 * Grille publique : chaque critère du diagnostic pèse un nombre de points (WEIGHTS, total 100).
 * Un critère « bon » ou « à savoir » rapporte tous ses points, « à améliorer » 40 %, « bloquant »
 * aucun ; un critère pas encore observé ne compte pas. Un seul critère bloquant plafonne le score
 * à 39 : un flux qu'on ne peut pas reprendre n'a jamais la moyenne. Sans flux : 0.
 *
 * Les critères qui relèvent d'un choix du média (image, infolettre) ne pèsent rien : ils sont
 * expliqués, pas notés.
 */
final class QualityScore
{
    /** @var array<string, int> critère => points */
    public const WEIGHTS = [
        'readable' => 20,
        'alive' => 15,
        'excerpt' => 15,
        'categories' => 18,
        'depth' => 10,
        'dates' => 8,
        'guid' => 8,
        'conditional' => 3,
        'tracking' => 2,
        'paywall' => 1,
    ];

    public const IMPROVE_SHARE = 0.4;

    public const BLOCKING_CAP = 39;

    /**
     * Cas qui ne comptent pas dans le score : pas encore observé, rien de récent pour juger, ou
     * catégories que nous n'avons pas encore relues (notre retard, pas un défaut du média), ou point
     * d'un flux fabriqué par une plateforme, que le média ne peut pas changer.
     */
    public const UNSCORED_OUTCOMES = ['not_observed', 'no_recent', 'pending_review', 'platform'];

    public function score(Diagnostic $diagnostic): int
    {
        $earned = 0.0;
        $possible = 0;
        $blocked = false;

        foreach ($diagnostic->criteria as $criterion) {
            if ($criterion->key === 'feed') {
                return 0;
            }
            $weight = self::WEIGHTS[$criterion->key] ?? 0;
            if ($criterion->level === DiagnosticLevel::Blocking) {
                $blocked = true;
            }
            if ($weight === 0 || in_array($criterion->outcome, self::UNSCORED_OUTCOMES, true)) {
                continue;
            }

            $possible += $weight;
            $earned += $weight * match ($criterion->level) {
                DiagnosticLevel::Good, DiagnosticLevel::Info => 1.0,
                DiagnosticLevel::Improve => self::IMPROVE_SHARE,
                DiagnosticLevel::Blocking => 0.0,
            };
        }

        $score = $possible === 0 ? 0 : (int) round(100 * $earned / $possible);

        return $blocked ? min($score, self::BLOCKING_CAP) : $score;
    }

    /** « Très bon », « Bon », « À améliorer », « Insuffisant ». */
    public function label(int $score): string
    {
        return match (true) {
            $score >= 85 => 'Très bon',
            $score >= 65 => 'Bon',
            $score >= 40 => 'À améliorer',
            default => 'Insuffisant',
        };
    }
}
