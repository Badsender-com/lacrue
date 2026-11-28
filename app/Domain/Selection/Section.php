<?php

declare(strict_types=1);

namespace App\Domain\Selection;

/** Une rubrique d'une édition : un thème ou une région. */
final readonly class Section
{
    public const THEME = 'theme';

    public const REGION = 'region';

    /** @param  list<ArticleCard>  $items  du plus récent au plus ancien ; l'article de tête, s'il est ici, en premier */
    public function __construct(
        public string $kind,
        public string $slug,
        public array $items,
    ) {}

    /** Clé de rotation des médias (media_exposures.theme) : « ecologie-et-climat », « region:bretagne ». */
    public function key(): string
    {
        return $this->kind === self::REGION ? 'region:'.$this->slug : $this->slug;
    }
}
