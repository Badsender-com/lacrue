<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retours des testeurs (T27) : anonymes, sans adresse email, sans adresse IP, sans lien avec un
 * abonné. Effacés après la durée de conservation (lacrue:purge-feedback).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->string('relevance', 16)->nullable(); // yes, partly, no
            $table->text('misfiled')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback');
    }
};
