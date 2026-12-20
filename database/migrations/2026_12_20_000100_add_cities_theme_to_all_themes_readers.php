<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Complète la migration du 19 décembre (ADR 046) : elle annonçait que les lecteurs qui avaient choisi
 * tous les thèmes recevraient le nouveau « Villes, campagnes et transports », mais le formulaire
 * enregistre toujours la liste des cases cochées, jamais une liste vide. Ces lecteurs avaient donc
 * les quinze autres thèmes, sans le nouveau.
 *
 * Ne sont touchés que les réglages qui contiennent tous les autres thèmes et n'ont pas été modifiés
 * depuis la scission : un lecteur qui a écarté ce thème après l'avoir vu dans le formulaire garde son choix.
 */
return new class extends Migration
{
    private const CITIES = 'villes-campagnes-et-transports';

    /** Les thèmes du dictionnaire au 19 décembre 2026, sans le nouveau. */
    private const OTHERS = [
        'ecologie-et-climat', 'social-et-travail', 'politique-et-institutions', 'justice-police-et-libertes',
        'racisme-migrations-et-extreme-droite', 'international', 'medias-et-numerique', 'feminismes-et-genres',
        'luttes-et-mouvements', 'economie', 'sante', 'education-et-jeunesse', 'culture-et-arts',
        'idees-histoire-et-sciences', 'sport-et-grand-air',
    ];

    /** Mise en production de la scission (UTC) : les réglages modifiés après sont des choix faits avec le nouveau thème sous les yeux. */
    private const SPLIT_DEPLOYED_AT = '2026-12-19 19:00:00';

    public function up(): void
    {
        DB::transaction(function (): void {
            $rows = DB::table('subscriber_preferences')
                ->where(fn ($q) => $q->whereNull('updated_at')->orWhere('updated_at', '<', self::SPLIT_DEPLOYED_AT))
                ->get(['id', 'themes']);

            foreach ($rows as $row) {
                $themes = json_decode((string) $row->themes, true);
                if (! is_array($themes) || in_array(self::CITIES, $themes, true) || array_diff(self::OTHERS, $themes) !== []) {
                    continue;
                }
                // Place du thème dans le formulaire : après « Social et travail ».
                $position = array_search('social-et-travail', $themes, true);
                array_splice($themes, $position === false ? count($themes) : (int) $position + 1, 0, [self::CITIES]);
                DB::table('subscriber_preferences')->where('id', $row->id)->update(['themes' => json_encode(array_values($themes))]);
            }
        });
    }

    public function down(): void
    {
        // Rien : on ne retire pas un thème à un lecteur sans savoir s'il l'a gardé de lui-même.
    }
};
