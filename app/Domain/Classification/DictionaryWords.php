<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lit les racines de mots des thèmes en base (ADR 016). */
final class DictionaryWords
{
    /**
     * Racines par thème, ou null si la table n'existe pas encore (installation avant migration) :
     * le dictionnaire garde alors celles du fichier.
     *
     * @return array<string, list<string>>|null
     */
    public static function fromDatabase(): ?array
    {
        try {
            if (! Schema::hasTable('theme_words')) {
                return null;
            }
            $words = [];
            foreach (DB::table('theme_words')->orderBy('id')->get(['theme', 'word']) as $row) {
                $words[(string) $row->theme][] = (string) $row->word;
            }

            return $words;
        } catch (QueryException) {
            return null;
        }
    }
}
