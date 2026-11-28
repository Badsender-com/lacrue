<?php

declare(strict_types=1);

namespace App\Domain\Selection;

/** Une édition composée pour un lecteur, prête pour le gabarit (T16) ou la prévisualisation (T17). */
final readonly class ComposedEdition
{
    /** @param  list<Section>  $sections  rubriques non vides, dans l'ordre d'affichage */
    public function __construct(
        public array $sections,
        public ?ArticleCard $lead,
        public ?int $discoverMediaId,
        public ?string $projectMessage,
    ) {}

    public function isEmpty(): bool
    {
        return $this->articleCount() === 0;
    }

    public function articleCount(): int
    {
        return array_sum(array_map(static fn (Section $s): int => count($s->items), $this->sections));
    }

    public function mediaCount(): int
    {
        $media = [];
        foreach ($this->sections as $section) {
            foreach ($section->items as $item) {
                $media[$item->mediaId] = true;
            }
        }

        return count($media);
    }

    /** @return list<int> */
    public function articleIds(): array
    {
        $ids = [];
        foreach ($this->sections as $section) {
            foreach ($section->items as $item) {
                $ids[] = $item->id;
            }
        }

        return $ids;
    }
}
