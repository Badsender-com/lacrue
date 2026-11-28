<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Opération de masse (docs/operations-de-masse.md) : pose la région des médias locaux depuis un CSV
 * versionné dans data/operations/ (colonnes slug, region). Ne remplit qu'une région vide : une région
 * réglée dans l'administration n'est jamais remplacée (ADR 013). Relançable sans effet.
 */
final class ApplyMediaRegions extends Command
{
    protected $signature = 'lacrue:apply-media-regions
        {csv : Fichier CSV (slug, region)}
        {--dry-run : Montre ce qui changerait, sans rien enregistrer}';

    protected $description = 'Pose la région des médias locaux qui n’en ont pas';

    public function handle(): int
    {
        $rows = $this->read((string) $this->argument('csv'));
        if ($rows === null) {
            return self::FAILURE;
        }

        $regions = array_keys((array) config('lacrue.regions'));
        $media = Media::query()->whereIn('slug', array_keys($rows))->get()->keyBy('slug');
        $errors = [];
        foreach ($rows as $slug => $region) {
            if (! $media->has($slug)) {
                $errors[] = "{$slug} : média inconnu.";
            }
            if (! in_array($region, $regions, true)) {
                $errors[] = "{$slug} : région inconnue « {$region} ».";
            }
        }
        if ($errors !== []) {
            array_map(fn (string $e) => $this->error($e), $errors);
            $this->error('Rien n’a été modifié.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $set = 0;
        $kept = [];
        DB::beginTransaction();
        try {
            foreach ($rows as $slug => $region) {
                $item = $media->get($slug);
                if (! $item instanceof Media) {
                    continue;
                }
                if ($item->region !== null && $item->region !== '') {
                    if ($item->region !== $region) {
                        $kept[] = "{$slug} : région déjà réglée (« {$item->region} »), gardée ; le fichier indique « {$region} ».";
                    }

                    continue;
                }
                $item->forceFill(['region' => $region])->save();
                $set++;
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->info(($dryRun ? 'Essai, rien n’est enregistré. ' : '').sprintf('%d lignes : %d régions posées, %d laissées telles quelles.', count($rows), $set, count($rows) - $set));
        array_map(fn (string $k) => $this->warn($k), $kept);

        return self::SUCCESS;
    }

    /** @return array<string, string>|null slug => région */
    private function read(string $path): ?array
    {
        if (! is_file($path) || ($handle = fopen($path, 'r')) === false) {
            $this->error("Fichier introuvable : {$path}");

            return null;
        }
        $header = fgetcsv($handle, escape: '');
        if (is_array($header) && isset($header[0])) {
            $header[0] = preg_replace('/^\x{FEFF}/u', '', (string) $header[0]);
        }
        if ($header !== ['slug', 'region']) {
            fclose($handle);
            $this->error('En-tête attendu, séparé par des virgules : slug,region');

            return null;
        }
        $rows = [];
        $errors = [];
        $number = 1;
        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $number++;
            if ($line === [null]) {
                continue;
            }
            if (count($line) !== 2) {
                $errors[] = "Ligne {$number} : 2 colonnes attendues, ".count($line).' trouvées.';

                continue;
            }
            [$slug, $region] = array_map(static fn ($v): string => trim((string) $v), $line);
            if (isset($rows[$slug])) {
                $errors[] = "Ligne {$number} : « {$slug} » figure déjà plus haut.";

                continue;
            }
            $rows[$slug] = $region;
        }
        fclose($handle);
        if ($errors !== []) {
            array_map(fn (string $e) => $this->error($e), $errors);
            $this->error('Rien n’a été modifié.');

            return null;
        }

        return $rows;
    }
}
