<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Media\FollowUp;
use App\Domain\Media\MediaCsvReader;
use App\Domain\Media\MediaImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class ImportMedias extends Command
{
    protected $signature = 'lacrue:import-medias {csv? : Chemin du fichier (par défaut : config lacrue.data.medias)}
        {--dry-run : Montre ce qui changerait, sans rien enregistrer}';

    protected $description = 'Crée ou met à jour les médias, leurs flux et leurs thèmes par défaut à partir d’un CSV';

    public function handle(MediaCsvReader $reader, MediaImporter $importer, FollowUp $followUp): int
    {
        $path = (string) ($this->argument('csv') ?? config('lacrue.data.medias'));

        try {
            $rows = $reader->read($path);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        DB::beginTransaction();
        try {
            $report = $importer->import($rows);
            $followUp->refresh();
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->info(($dryRun ? 'Essai, rien n’est enregistré. ' : '').sprintf(
            '%d médias lus : %d créés, %d mis à jour ; flux : %d créés, %d mis à jour ; %d thèmes par défaut ajoutés.',
            count($rows), $report->mediaCreated, $report->mediaUpdated,
            $report->feedsCreated, $report->feedsUpdated, $report->themesAdded,
        ));
        foreach ($report->warnings as $warning) {
            $this->warn($warning);
        }

        return self::SUCCESS;
    }
}
