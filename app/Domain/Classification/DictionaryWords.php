<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lit les racines de mots des thèmes (ADR 016) et leurs mots exclus (ADR 031) en base. */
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
        return self::read('theme_words');
    }

    /**
     * Mots exclus par thème, ou null si la table n'existe pas encore : le dictionnaire garde alors
     * ceux du fichier.
     *
     * @return array<string, list<string>>|null
     */
    public static function exclusionsFromDatabase(): ?array
    {
        return self::read('theme_word_exclusions');
    }

    /** @return array<string, list<string>>|null */
    private static function read(string $table): ?array
    {
        try {
            if (! Schema::hasTable($table)) {
                return null;
            }
            $words = [];
            foreach (DB::table($table)->orderBy('id')->get(['theme', 'word']) as $row) {
                $words[(string) $row->theme][] = (string) $row->word;
            }

            return $words;
        } catch (QueryException) {
            return null;
        }
    }
}
