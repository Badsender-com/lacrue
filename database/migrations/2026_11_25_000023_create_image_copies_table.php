<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copies allégées des images des articles et des logos des médias, servies par l'instance (T39,
 * ADR 019) : le serveur d'un média ne voit plus l'adresse IP des lecteurs. Rien sur les abonnés.
 *
 * Les octets sont gardés en base64 dans une colonne texte : même comportement sous SQLite et
 * PostgreSQL (une colonne bytea demande une liaison PDO particulière que Laravel ne fait pas).
 * Une ligne sans contenu note un essai en échec, pour ne pas retélécharger à chaque passe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_copies', function (Blueprint $table): void {
            $table->char('hash', 64)->primary();          // SHA-256 de l'adresse d'origine
            $table->text('source_url');
            $table->string('mime_type', 20)->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('size')->nullable();   // octets de la copie
            $table->longText('content')->nullable();       // base64 ; null : pas (encore) de copie
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('failure', 255)->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('last_used_at')->nullable(); // dernière édition composée avec cette image
            $table->timestamps();

            $table->index('last_used_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_copies');
    }
};
