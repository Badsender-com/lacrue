<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La désinscription efface désormais l'abonné (décision du 21 novembre 2026) : les adresses
 * gardées jusque-là avec le statut « désinscrit » sont effacées (réglages, choix de médias et
 * éditions suivent par clés étrangères en cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscribers')->where('status', 'unsubscribed')->delete();
    }

    public function down(): void
    {
        // Rien à restaurer.
    }
};
