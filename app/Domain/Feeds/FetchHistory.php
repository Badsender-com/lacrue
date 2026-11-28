<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use DateTimeImmutable;

/** Ce qu'on sait d'un flux au moment de choisir son prochain intervalle (T40). Sans base de données. */
final readonly class FetchHistory
{
    /**
     * @param  int  $currentMinutes  intervalle en cours
     * @param  int  $slowerReads  lectures de suite qui permettaient d'espacer (hystérésis)
     * @param  list<DateTimeImmutable>  $moments  moment de parution des articles récents du flux (FetchInterval::moment)
     * @param  int  $feedSize  nombre d'articles que le flux affiche (dernière lecture complète), 0 si inconnu
     * @param  int  $newCount  articles nouveaux à cette lecture
     * @param  int  $knownCount  articles de cette lecture déjà connus
     * @param  bool  $firstRead  aucun article du flux n'était connu avant cette lecture
     * @param  bool  $notModified  réponse 304 : rien n'a changé depuis la lecture précédente
     */
    public function __construct(
        public int $currentMinutes,
        public int $slowerReads = 0,
        public array $moments = [],
        public int $feedSize = 0,
        public int $newCount = 0,
        public int $knownCount = 0,
        public bool $firstRead = false,
        public bool $notModified = false,
    ) {}
}
