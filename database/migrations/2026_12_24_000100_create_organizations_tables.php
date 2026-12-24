<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ADR 050 : un média peut appartenir à plusieurs organisations (Coop-médias, Mutu, Spiil…).
 * Chaque valeur du texte libre `media.network` devient une organisation reliée à ses médias,
 * puis la colonne est retirée. Plusieurs noms séparés par « ; » donnent plusieurs organisations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();                  // stable : sert d'adresse au filtre de l'annuaire
            $table->string('name');
            $table->string('website_url', 2048)->nullable();
            $table->timestamps();
        });
        Schema::create('media_organization', function (Blueprint $table): void {
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->primary(['media_id', 'organization_id']);
            $table->index('organization_id');
        });

        $ids = [];
        foreach (DB::table('media')->whereNotNull('network')->orderBy('id')->get(['id', 'network']) as $media) {
            foreach (explode(';', (string) $media->network) as $name) {
                $name = trim($name);
                if ($name === '') {
                    continue;
                }
                // Même nom à la casse ou aux accents près : une seule organisation.
                $slug = Str::slug($name) ?: 'organisation-'.substr(hash('sha256', $name), 0, 8);
                $ids[$slug] ??= DB::table('organizations')->insertGetId(['slug' => $slug, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('media_organization')->insertOrIgnore(['media_id' => $media->id, 'organization_id' => $ids[$slug]]);
            }
        }

        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('network'));
    }

    public function down(): void
    {
        // En texte : plusieurs organisations peuvent dépasser 255 caractères.
        Schema::table('media', fn (Blueprint $table) => $table->text('network')->nullable());

        $names = [];
        foreach (DB::table('media_organization')->join('organizations', 'organizations.id', '=', 'organization_id')->orderBy('name')->get(['media_id', 'name']) as $row) {
            $names[$row->media_id][] = $row->name;
        }
        foreach ($names as $mediaId => $list) {
            DB::table('media')->where('id', $mediaId)->update(['network' => implode(' ; ', $list)]);
        }

        Schema::dropIfExists('media_organization');
        Schema::dropIfExists('organizations');
    }
};
