<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR 046 : « Culture et idées » devient « Culture et arts » et « Idées, histoire et sciences » ;
 * nouveau thème « Villes, campagnes et transports ». Les choix des abonnés sont gardés : qui
 * suivait Culture et idées suit les deux thèmes qui en viennent ; personne ne reçoit d'office le
 * nouveau thème (préférences déclarées), sauf les lecteurs qui ont choisi « tous les thèmes ».
 */
return new class extends Migration
{
    private const OLD = 'culture-et-idees';

    private const ARTS = 'culture-et-arts';

    private const IDEAS = 'idees-histoire-et-sciences';

    private const CITIES = 'villes-campagnes-et-transports';

    /** Racines de l'ancien thème qui vont aux idées ; les autres restent à la culture. */
    private const IDEAS_WORDS = ['histoire', 'historien', 'idees', 'philosoph', 'philosophie', 'religion', 'science'];

    /** Racines retirées : elles disent la forme d'un texte, pas son sujet (docs/classement-diagnostic.md). */
    private const DROPPED_WORDS = ['critique'];

    /** Racines nouvelles des idées, et du nouveau thème (comme dans data/dictionnaire.json). */
    private const NEW_IDEAS_WORDS = ['sociolog', 'anthropolog', 'intellectuel'];

    /** Rubriques des médias qui vont aux idées plutôt qu'à la culture. */
    private const IDEAS_CATEGORY = '/^(histoire|historique|memoires?|idees?|philosophie|sociologie|anthropologie|sciences?|religions?|essais?|pensees?|debats? d idees|histoire sociale|sciences humaines|sciences sociales|recherche)$/';

    /** Rubriques des médias qui reviennent au nouveau thème. */
    private const CITIES_CATEGORY = '/^(transports?|mobilites?|velos?|urbanisme|amenagement( du territoire)?|territoires?|ruralites?|villes?|monde rural|campagnes?|trains?|ferroviaire|rail|tramway|metro|deplacements?|quartiers?)$/';

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $file = json_decode((string) file_get_contents(base_path('data/dictionnaire.json')), true);
            $cities = [];
            $citiesExcluded = [];
            foreach (is_array($file) ? ($file['themes'] ?? []) : [] as $theme) {
                if (($theme['slug'] ?? null) === self::CITIES) {
                    $cities = array_values(array_unique($theme['mots'] ?? []));
                    $citiesExcluded = array_values(array_unique($theme['exclus'] ?? []));
                }
            }

            // Racines : les idées prennent les leurs, la culture garde le reste ; le nouveau thème vient du fichier.
            DB::table('theme_words')->where('theme', self::OLD)->whereIn('word', self::DROPPED_WORDS)->delete();
            DB::table('theme_words')->where('theme', self::OLD)->whereIn('word', self::IDEAS_WORDS)->update(['theme' => self::IDEAS]);
            DB::table('theme_words')->where('theme', self::OLD)->update(['theme' => self::ARTS]);
            $taken = DB::table('theme_words')->pluck('word')->all();
            foreach ([self::IDEAS => self::NEW_IDEAS_WORDS, self::CITIES => $cities] as $theme => $words) {
                foreach (array_diff($words, $taken) as $word) {
                    DB::table('theme_words')->insert(['theme' => $theme, 'word' => $word, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
            DB::table('theme_word_exclusions')->where('theme', self::OLD)->update(['theme' => self::ARTS]);
            foreach ($citiesExcluded as $word) {
                DB::table('theme_word_exclusions')->insertOrIgnore(['theme' => self::CITIES, 'word' => $word, 'created_at' => $now, 'updated_at' => $now]);
            }

            // Abonnés : l'ancien thème est remplacé, à sa place, par les deux qui en viennent.
            foreach (DB::table('subscriber_preferences')->get(['id', 'themes']) as $row) {
                $themes = json_decode((string) $row->themes, true);
                if (! is_array($themes) || ! in_array(self::OLD, $themes, true)) {
                    continue;
                }
                $replaced = [];
                foreach ($themes as $slug) {
                    array_push($replaced, ...($slug === self::OLD ? [self::ARTS, self::IDEAS] : [$slug]));
                }
                DB::table('subscriber_preferences')->where('id', $row->id)
                    ->update(['themes' => json_encode(array_values(array_unique($replaced)))]);
            }

            // Thèmes par défaut des médias et des flux : la culture d'abord ; l'équipe passe aux idées
            // les revues d'idées, d'après leurs articles reclassés.
            DB::table('media_themes')->where('theme', self::OLD)->update(['theme' => self::ARTS]);
            DB::table('feeds')->where('default_theme', self::OLD)->update(['default_theme' => self::ARTS]);
            DB::table('article_themes')->where('theme', self::OLD)->update(['theme' => self::ARTS]);

            // Rubriques : partagées d'après leur nom.
            foreach (DB::table('category_mappings')->where('theme', self::OLD)->get(['id', 'normalized_value']) as $row) {
                $theme = preg_match(self::IDEAS_CATEGORY, (string) $row->normalized_value) === 1 ? self::IDEAS : self::ARTS;
                DB::table('category_mappings')->where('id', $row->id)->update(['theme' => $theme]);
            }
            foreach (DB::table('category_mappings')->get(['id', 'normalized_value', 'status', 'theme']) as $row) {
                if (preg_match(self::CITIES_CATEGORY, (string) $row->normalized_value) !== 1) {
                    continue;
                }
                if ($row->status === 'validated' && in_array($row->theme, ['ecologie-et-climat', 'social-et-travail'], true)) {
                    DB::table('category_mappings')->where('id', $row->id)->update(['theme' => self::CITIES, 'updated_at' => $now]);
                } elseif (in_array($row->status, ['rejected', 'proposed'], true) && $row->theme === null) {
                    // Refusées faute de thème : reproposées, l'équipe les valide.
                    DB::table('category_mappings')->where('id', $row->id)->update(['status' => 'proposed', 'theme' => self::CITIES, 'updated_at' => $now]);
                }
            }

            // Rotation des médias (DiversityPicker) : les deux thèmes héritent de l'historique.
            foreach (DB::table('media_exposures')->where('theme', self::OLD)->get(['media_id', 'edition_date']) as $row) {
                foreach ([self::ARTS, self::IDEAS] as $theme) {
                    DB::table('media_exposures')->insertOrIgnore(['media_id' => $row->media_id, 'theme' => $theme, 'edition_date' => $row->edition_date]);
                }
            }
            DB::table('media_exposures')->where('theme', self::OLD)->delete();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('theme_words')->where('theme', self::CITIES)->delete();
            DB::table('theme_word_exclusions')->where('theme', self::CITIES)->delete();
            DB::table('theme_words')->where('theme', self::IDEAS)->whereIn('word', self::NEW_IDEAS_WORDS)->delete();
            DB::table('theme_words')->whereIn('theme', [self::ARTS, self::IDEAS])->update(['theme' => self::OLD]);
            DB::table('theme_word_exclusions')->whereIn('theme', [self::ARTS, self::IDEAS])->update(['theme' => self::OLD]);
            foreach (DB::table('subscriber_preferences')->get(['id', 'themes']) as $row) {
                $themes = json_decode((string) $row->themes, true);
                if (! is_array($themes)) {
                    continue;
                }
                $merged = array_values(array_unique(array_map(fn (string $s): string => in_array($s, [self::ARTS, self::IDEAS], true) ? self::OLD : $s, array_diff($themes, [self::CITIES]))));
                DB::table('subscriber_preferences')->where('id', $row->id)->update(['themes' => json_encode($merged)]);
            }
            foreach (['media_themes', 'article_themes'] as $table) {
                DB::table($table)->where('theme', self::IDEAS)->whereExists(fn ($q) => $q->from($table.' as o')->whereColumn('o.'.($table === 'media_themes' ? 'media_id' : 'article_id'), $table.'.'.($table === 'media_themes' ? 'media_id' : 'article_id'))->where('o.theme', self::ARTS))->delete();
                DB::table($table)->whereIn('theme', [self::ARTS, self::IDEAS])->update(['theme' => self::OLD]);
                DB::table($table)->where('theme', self::CITIES)->delete();
            }
            DB::table('feeds')->whereIn('default_theme', [self::ARTS, self::IDEAS])->update(['default_theme' => self::OLD]);
            DB::table('feeds')->where('default_theme', self::CITIES)->update(['default_theme' => null]);
            DB::table('category_mappings')->whereIn('theme', [self::ARTS, self::IDEAS])->update(['theme' => self::OLD]);
            DB::table('category_mappings')->where('theme', self::CITIES)->where('status', 'validated')->update(['theme' => 'ecologie-et-climat']);
            DB::table('category_mappings')->where('theme', self::CITIES)->update(['status' => 'rejected', 'theme' => null]);
            DB::table('media_exposures')->where('theme', self::IDEAS)->delete();
            DB::table('media_exposures')->where('theme', self::ARTS)->update(['theme' => self::OLD]);
            DB::table('media_exposures')->where('theme', self::CITIES)->delete();
        });
    }
};
