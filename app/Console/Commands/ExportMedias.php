<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Media\MediaCsvExporter;
use Illuminate\Console\Command;

/** Exporte les médias de la base au format de medias.csv (ADR 014), sur la sortie ou dans un fichier. */
final class ExportMedias extends Command
{
    protected $signature = 'lacrue:export-medias {path? : Fichier à écrire (par défaut : la sortie standard)}';

    protected $description = 'Écrit les médias de la base au format de data/medias.csv';

    public function handle(MediaCsvExporter $exporter): int
    {
        $path = $this->argument('path');
        $stream = is_string($path) ? fopen($path, 'w') : fopen('php://stdout', 'w');
        if ($stream === false) {
            $this->error('Impossible d’écrire le fichier.');

            return self::FAILURE;
        }
        $count = $exporter->write($stream);
        fclose($stream);
        if (is_string($path)) {
            $this->info("{$count} médias écrits dans {$path}.");
        }

        return self::SUCCESS;
    }
}
