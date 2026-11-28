<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mot de La Crue : affiché une seule fois dans le prochain envoi de chaque abonné.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_messages', function (Blueprint $table) {
            $table->id();
            $table->text('body');
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('project_message_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->timestamp('delivered_at');
            $table->unique(['project_message_id', 'subscriber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_message_deliveries');
        Schema::dropIfExists('project_messages');
    }
};
