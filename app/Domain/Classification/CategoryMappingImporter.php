<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\MappingStatus;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SplFileObject;

/**
 * Charge les correspondances proposées par l'audit (correspondances-proposees.csv)
 * dans category_mappings, pour la relecture humaine (T12).
 *
 * Statuts du fichier : « theme » (suggestion) et « sans » (rien trouvé) donnent une
 * correspondance proposée ; « bruit » une correspondance écartée, sans thème, car ces
 * valeurs sont déjà ignorées par la liste de bruit du dictionnaire.
 * Une correspondance déjà validée ou écartée à la main n'est jamais modifiée.
 */
final class CategoryMappingImporter
{
    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly Normalizer $normalizer = new Normalizer,
    ) {}

    /** @return array{created: int, updated: int, skipped: int, unknown_media: list<string>} */
    public function import(string $path): array
    {
        $mediaIds = Media::query()->pluck('id', 'name')->all();
        [$pairs, $unknownMedia] = $this->aggregate($this->rows($path), $mediaIds);

        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'unknown_media' => array_values(array_unique($unknownMedia))];

        DB::transaction(function () use ($pairs, &$result): void {
            $existing = CategoryMapping::query()->get()
                ->keyBy(fn (CategoryMapping $m): string => $m->media_id.'|'.$m->normalized_value);

            $now = now();
            $inserts = [];
            foreach ($pairs as $key => $pair) {
                $mapping = $existing->get($key);
                if ($mapping === null) {
                    $inserts[] = $pair + ['created_at' => $now, 'updated_at' => $now];
                    $result['created']++;
                } elseif ($mapping->status === MappingStatus::Proposed) {
                    $mapping->update(['articles_count' => $pair['articles_count'], 'theme' => $mapping->theme ?? $pair['theme']]);
                    $result['updated']++;
                } else {
                    $result['skipped']++;
                }
            }

            foreach (array_chunk($inserts, 500) as $chunk) {
                CategoryMapping::query()->insert($chunk);
            }
        });

        return $result;
    }

    /**
     * Regroupe les valeurs qui se normalisent de la même façon pour un même média
     * (« Médias » et « medias »), en additionnant leurs articles.
     *
     * @param  iterable<array<string, string>>  $rows
     * @param  array<string, int>  $mediaIds  nom => id
     * @return array{0: array<string, array{media_id: int, value: string, normalized_value: string, theme: ?string, status: string, articles_count: int}>, 1: list<string>}
     */
    private function aggregate(iterable $rows, array $mediaIds): array
    {
        $unknownMedia = [];
        $pairs = [];
        foreach ($rows as $row) {
            $mediaId = $mediaIds[$row['media']] ?? null;
            if ($mediaId === null) {
                $unknownMedia[] = $row['media'];

                continue;
            }

            $normalized = $this->normalizer->normalize($row['valeur']);
            if ($normalized === '') {
                continue;
            }

            $key = $mediaId.'|'.$normalized;
            $count = (int) $row['articles'];
            if (isset($pairs[$key])) {
                $pairs[$key]['articles_count'] += $count;

                continue;
            }

            $isNoise = $row['statut'] === 'bruit';
            $pairs[$key] = [
                'media_id' => $mediaId,
                'value' => $row['valeur'],
                'normalized_value' => $normalized,
                'theme' => $isNoise ? null : $this->firstTheme($row['themes_proposes']),
                'status' => ($isNoise ? MappingStatus::Rejected : MappingStatus::Proposed)->value,
                'articles_count' => $count,
            ];
        }

        return [$pairs, $unknownMedia];
    }

    /** « Écologie et climat; Féminismes et genres » → « ecologie-et-climat ». */
    private function firstTheme(string $labels): ?string
    {
        foreach (explode(';', $labels) as $label) {
            $slug = trim($label) === '' ? null : $this->dictionary->slugForLabel($label);
            if ($slug !== null) {
                return $slug;
            }
        }

        return null;
    }

    /** @return iterable<array<string, string>> */
    private function rows(string $path): iterable
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Fichier introuvable : {$path}");
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl(',', '"', '');

        $header = null;
        foreach ($file as $fields) {
            /** @var list<string|null> $fields */
            if ($header === null) {
                $header = array_map(static fn (?string $h): string => trim((string) $h, " \u{FEFF}"), $fields);

                continue;
            }

            /** @var array<string, string> $row */
            $row = array_combine($header, array_map(static fn (?string $v): string => trim((string) $v), array_pad($fields, count($header), '')));

            yield $row;
        }
    }
}
