<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

/** Textes d'un diagnostic, tirés de lang/{langue}/diagnostic.php. */
final class DiagnosticPresenter
{
    /** @return array{key: string, level: string, level_label: string, label: string, text: string, advice: string} */
    public function criterion(Criterion $criterion): array
    {
        // Les durées citées dans les textes viennent de la configuration, jamais recopiées.
        $params = $criterion->params + [
            'instance' => (string) config('lacrue.instance_name'),
            'fetch_minutes' => (int) config('lacrue.fetch.interval.min_minutes'),
            'silent_days' => (int) config('lacrue.fetch.silent_after_days'),
        ];
        $base = match ($criterion->outcome) {
            'not_observed' => 'diagnostic.not_observed',
            'platform' => 'diagnostic.platform',
            default => "diagnostic.criteria.{$criterion->key}.{$criterion->outcome}",
        };

        return [
            'key' => $criterion->key,
            'level' => $criterion->level->value,
            'level_label' => (string) __("diagnostic.levels.{$criterion->level->value}"),
            'label' => (string) __("diagnostic.criteria.{$criterion->key}.label"),
            'text' => (string) __("{$base}.text", $params),
            'advice' => (string) __($this->adviceKey($base, $criterion->params['cms'] ?? null), $params),
        ];
    }

    /** Conseil propre à l'outil de publication du média (« advice_wordpress ») quand il existe. */
    private function adviceKey(string $base, mixed $cms): string
    {
        $cms = is_string($cms) ? strtolower($cms) : null; // « WordPress » en base
        $specific = $cms !== null && preg_match('/^[a-z]+$/', $cms) === 1 ? "{$base}.advice_{$cms}" : null;

        return $specific !== null && __($specific) !== $specific ? $specific : "{$base}.advice";
    }

    public function status(Diagnostic $diagnostic): string
    {
        return (string) __("diagnostic.status.{$diagnostic->status->value}");
    }
}
