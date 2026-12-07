<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mots exclus des thèmes, en base (ADR 031), amorcés depuis la clé « exclus » de chaque thème dans
 * data/dictionnaire.json : un mot exclu ne compte pour aucune racine de son thème (« livreur » pour
 * la racine « livre »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('theme_word_exclusions', function (Blueprint $table): void {
            $table->id();
            $table->string('theme', 60);
            $table->string('word', 60);       // mot normalisé : minuscules, sans accents
            $table->timestamps();
            $table->unique(['theme', 'word']);
        });

        $path = (string) config('lacrue.data.dictionary');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $now = now();
        foreach (is_array($data) ? ($data['themes'] ?? []) : [] as $theme) {
            $rows = array_map(fn (string $word): array => ['theme' => $theme['slug'], 'word' => $word, 'created_at' => $now, 'updated_at' => $now], array_values(array_unique($theme['exclus'] ?? [])));
            if ($rows !== []) {
                DB::table('theme_word_exclusions')->insert($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('theme_word_exclusions');
    }
};
