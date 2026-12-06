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
            'advice' => (string) __("{$base}.advice", $params),
        ];
    }

    public function status(Diagnostic $diagnostic): string
    {
        return (string) __("diagnostic.status.{$diagnostic->status->value}");
    }
}
