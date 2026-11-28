<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Classification\Dictionary;
use App\Domain\Media\MediaSettings;
use App\Enums\FollowStatus;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Opération de masse (docs/operations-de-masse.md) : pose les thèmes par défaut d'une liste de
 * médias, et en écarte certains avec une raison, depuis un CSV versionné dans data/operations/
 * (colonnes slug, theme_1, theme_2, raison_ecarte). Ne touche jamais un média qui a déjà des
 * thèmes ni un média déjà écarté (réglages de l'équipe, ADR 013). Relançable sans effet.
 */
final class ApplyMediaThemes extends Command
{
    protected $signature = 'lacrue:apply-media-themes
        {csv : Fichier CSV (slug, theme_1, theme_2, raison_ecarte)}
        {--dry-run : Montre ce qui changerait, sans rien enregistrer}';

    protected $description = 'Pose les thèmes par défaut de médias sans thème, et écarte ceux qui ne sont pas des médias';

    public function handle(MediaSettings $settings, Dictionary $dictionary): int
    {
        $rows = $this->read((string) $this->argument('csv'));
        if ($rows === null) {
            return self::FAILURE;
        }

        // Vérifications avant d'écrire quoi que ce soit.
        $media = Media::query()->with('themes')->whereIn('slug', array_column($rows, 'slug'))->get()->keyBy('slug');
        $errors = [];
        foreach ($rows as $row) {
            if (! $media->has($row['slug'])) {
                $errors[] = "{$row['slug']} : média inconnu.";
            }
            foreach ($row['themes'] as $theme) {
                if (! $dictionary->hasTheme($theme)) {
                    $errors[] = "{$row['slug']} : thème inconnu « {$theme} ».";
                }
            }
            if ($row['themes'] === [] && $row['reason'] === '') {
                $errors[] = "{$row['slug']} : ni thème ni raison d'écarter.";
            }
        }
        if ($errors !== []) {
            array_map(fn (string $e) => $this->error($e), $errors);
            $this->error('Rien n’a été modifié.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $wanted = [];
        $excluded = 0;
        $skipped = [];
        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                $item = $media->get($row['slug']);
                if (! $item instanceof Media) {
                    continue;
                }
                if ($row['reason'] !== '') {
                    if ($item->follow_status === FollowStatus::Excluded) {
                        $skipped[] = "{$item->slug} : déjà écarté, laissé tel quel.";

                        continue;
                    }
                    $item->forceFill(['follow_status' => FollowStatus::Excluded, 'follow_reason' => null, 'excluded_reason' => $row['reason'], 'follow_updated_at' => now()])->save();
                    $excluded++;

                    continue;
                }
                if ($item->follow_status === FollowStatus::Excluded) {
                    $skipped[] = "{$item->slug} : écarté, laissé tel quel.";

                    continue;
                }
                if ($item->themes->isNotEmpty()) {
                    $skipped[] = "{$item->slug} : a déjà des thèmes (".$item->themes->sortBy('rank')->pluck('theme')->implode(', ').'), laissés tels quels.';

                    continue;
                }
                $wanted[$item->id] = ['themes' => $row['themes'], 'paywall' => $item->paywall_status?->value, 'region' => $item->region];
            }
            $result = $settings->apply($wanted);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->info(($dryRun ? 'Essai, rien n’est enregistré. ' : '').sprintf(
            '%d lignes : %d médias reçoivent leurs thèmes (%d articles reclassés), %d écartés, %d laissés tels quels.',
            count($rows), $result['changed'], $result['reclassified'], $excluded, count($skipped),
        ));
        array_map(fn (string $s) => $this->warn($s), $skipped);

        return self::SUCCESS;
    }

    /** @return list<array{slug: string, themes: list<string>, reason: string}>|null */
    private function read(string $path): ?array
    {
        if (! is_file($path) || ($handle = fopen($path, 'r')) === false) {
            $this->error("Fichier introuvable : {$path}");

            return null;
        }
        $header = fgetcsv($handle, escape: '');
        if (is_array($header) && isset($header[0])) {
            $header[0] = preg_replace('/^\x{FEFF}/u', '', (string) $header[0]); // BOM d'un tableur
        }
        if ($header !== ['slug', 'theme_1', 'theme_2', 'raison_ecarte']) {
            fclose($handle);
            $this->error('En-tête attendu, séparé par des virgules : slug,theme_1,theme_2,raison_ecarte');

            return null;
        }
        $rows = [];
        $errors = [];
        $seen = [];
        $number = 1;
        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $number++;
            if ($line === [null]) {
                continue;
            }
            // Une virgule non protégée dans la raison ferait une colonne de plus : refusée, jamais coupée.
            if (count($line) !== 4) {
                $errors[] = "Ligne {$number} : 4 colonnes attendues, ".count($line).' trouvées (raison avec une virgule ? mettez-la entre guillemets).';

                continue;
            }
            [$slug, $first, $second, $reason] = array_map(static fn ($v): string => trim((string) $v), $line);
            if (isset($seen[$slug])) {
                $errors[] = "Ligne {$number} : « {$slug} » figure déjà ligne {$seen[$slug]}.";

                continue;
            }
            $seen[$slug] = $number;
            $rows[] = ['slug' => $slug, 'themes' => array_values(array_unique(array_filter([$first, $second], static fn (string $t): bool => $t !== ''))), 'reason' => $reason];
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
