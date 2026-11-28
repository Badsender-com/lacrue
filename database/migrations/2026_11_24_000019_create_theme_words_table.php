<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Racines de mots des thèmes, en base (ADR 016), amorcées depuis data/dictionnaire.json.
 * Les thèmes eux-mêmes (identifiant, libellé, ordre) restent dans le fichier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('theme_words', function (Blueprint $table): void {
            $table->id();
            $table->string('theme', 60);
            $table->string('word', 60);       // racine normalisée : minuscules, sans accents
            $table->timestamps();
            $table->unique(['theme', 'word']);
        });

        $path = (string) config('lacrue.data.dictionary');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $now = now();
        foreach (is_array($data) ? ($data['themes'] ?? []) : [] as $theme) {
            $rows = array_map(fn (string $word): array => ['theme' => $theme['slug'], 'word' => $word, 'created_at' => $now, 'updated_at' => $now], array_values(array_unique($theme['mots'] ?? [])));
            if ($rows !== []) {
                DB::table('theme_words')->insert($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('theme_words');
    }
};
