<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Feeds\Diagnostic\DiagnosticPresenter;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Models\Media;
use Illuminate\Console\Command;

final class DiagnoseFeeds extends Command
{
    protected $signature = 'lacrue:diagnose {--media= : Détail du diagnostic d’un média (slug)}';

    protected $description = 'Diagnostic du flux de chaque média : repris, à améliorer, pas encore repris';

    public function handle(MediaDiagnostic $diagnostic, DiagnosticPresenter $presenter): int
    {
        $started = microtime(true);
        $slug = $this->option('media');
        $media = Media::query()->with('feeds')->when($slug, fn ($q) => $q->where('slug', $slug))->orderBy('name')->get();

        if ($media->isEmpty()) {
            $this->error('Aucun média trouvé.');

            return self::FAILURE;
        }

        $rows = [];
        $counts = [];
        foreach ($media as $item) {
            $result = $diagnostic->diagnose($item);
            $counts[$result->status->value] = ($counts[$result->status->value] ?? 0) + 1;

            if ($slug) {
                $this->line("<options=bold>{$item->name}</> : {$presenter->status($result)}");
                foreach ($result->criteria as $criterion) {
                    $text = $presenter->criterion($criterion);
                    $this->line(sprintf('  [%s] %s : %s', $text['level_label'], $text['label'], $text['text']));
                    if ($text['advice'] !== '') {
                        $this->line('      → '.$text['advice']);
                    }
                }

                continue;
            }

            $reason = $result->mainReason === null ? '' : $presenter->criterion($result->mainReason)['label'];
            $rows[] = [$item->slug, $presenter->status($result), $reason, count($result->issues())];
        }

        if (! $slug) {
            $this->table(['Média', 'Statut', 'Raison principale', 'Points'], $rows);
        }

        $summary = collect($counts)->map(fn (int $n, string $status): string => $n.' '.mb_strtolower((string) __("diagnostic.status.{$status}")))->implode(', ');
        $this->info(sprintf('%d médias diagnostiqués en %.2f s : %s.', $media->count(), microtime(true) - $started, $summary));

        return self::SUCCESS;
    }
}
