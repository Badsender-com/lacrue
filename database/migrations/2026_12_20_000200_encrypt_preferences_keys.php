<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T46 : la clé personnelle du centre de préférences n'est plus gardée en clair. Elle est chiffrée
 * avec APP_KEY (il faut la relire pour écrire les liens de chaque lettre) et retrouvée par son
 * empreinte SHA-256. Une copie de la base sans APP_KEY ne donne plus accès aux réglages ni à la
 * désinscription des personnes inscrites. Les liens déjà envoyés restent valables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->string('preferences_key_hash', 64)->nullable()->after('preferences_key');
        });
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->dropUnique(['preferences_key']);
        });
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->text('preferences_key')->change();
        });

        DB::table('subscribers')->select(['id', 'preferences_key'])->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $key = (string) $row->preferences_key;
                DB::table('subscribers')->where('id', $row->id)->update([
                    'preferences_key_hash' => hash('sha256', $key),
                    'preferences_key' => Crypt::encryptString($key),
                ]);
            }
        });

        Schema::table('subscribers', function (Blueprint $table): void {
            $table->unique('preferences_key_hash');
        });
    }

    public function down(): void
    {
        DB::table('subscribers')->select(['id', 'preferences_key'])->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('subscribers')->where('id', $row->id)->update(['preferences_key' => Crypt::decryptString((string) $row->preferences_key)]);
            }
        });
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->dropUnique(['preferences_key_hash']);
            $table->dropColumn('preferences_key_hash');
        });
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->string('preferences_key', 64)->change();
        });
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->unique('preferences_key');
        });
    }
};
