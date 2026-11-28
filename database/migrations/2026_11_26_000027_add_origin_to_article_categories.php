<?php

declare(strict_types=1);

use App\Domain\Classification\Normalizer;
use App\Domain\Classification\UrlSections;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rubriques de l'adresse (ADR 023) : elles s'enregistrent à côté des catégories du flux, avec
 * leur origine. Les articles déjà en base reçoivent les leurs. Relançable : une rubrique déjà
 * présente pour un article n'est pas ajoutée deux fois. Le reclassement se fait ensuite par
 * `lacrue:classify --all` (docs/operations-de-masse.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('article_categories', 'origin')) {
            Schema::table('article_categories', function (Blueprint $table): void {
                $table->string('origin', 8)->default('feed'); // App\Models\ArticleCategory::ORIGIN_*
            });
        }

        $sections = new UrlSections;
        $normalizer = new Normalizer;

        DB::table('articles')->orderBy('id')->select(['id', 'url'])->chunkById(500, function ($articles) use ($sections, $normalizer): void {
            $existing = [];
            foreach (DB::table('article_categories')->whereIn('article_id', $articles->pluck('id'))->get(['article_id', 'normalized_value']) as $row) {
                $existing[$row->article_id.'|'.$row->normalized_value] = true;
            }

            $rows = [];
            foreach ($articles as $article) {
                foreach ($sections->sections((string) $article->url) as $value) {
                    $normalized = mb_substr($normalizer->normalize($value), 0, 500);
                    if (! isset($existing[$article->id.'|'.$normalized])) {
                        $existing[$article->id.'|'.$normalized] = true;
                        $rows[] = ['article_id' => $article->id, 'value' => $value, 'normalized_value' => $normalized, 'origin' => 'url'];
                    }
                }
            }
            if ($rows !== []) {
                DB::table('article_categories')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        DB::table('article_categories')->where('origin', 'url')->delete();
        Schema::table('article_categories', function (Blueprint $table): void {
            $table->dropColumn('origin');
        });
    }
};
