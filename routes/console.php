<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Une seule ligne de cron (`schedule:run` chaque minute, ou clevercloud/cron.json) suffit.

// Collecte : chaque minute, les flux dont la lecture est due. Une passe longue
// (première collecte) ne se chevauche pas avec la suivante.
Schedule::command('lacrue:fetch')
    ->everyMinute()
    ->withoutOverlapping(30)
    ->onOneServer();

// Images servies par l'instance (T39, ADR 019) : copies faites à l'avance, jamais pendant l'envoi.
Schedule::command('lacrue:cache-images')
    ->everyFiveMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();

// Réputation des domaines (T37, ADR 047) : vérifiés à l'avance, jamais pendant l'envoi.
Schedule::command('lacrue:check-domains')
    ->hourlyAt(7)
    ->withoutOverlapping(15)
    ->onOneServer();

// Copies d'images inutilisées depuis 90 jours (comme les éditions) : effacées.
Schedule::command('lacrue:purge-images')
    ->dailyAt('04:20')
    ->timezone((string) config('lacrue.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Inscriptions non confirmées depuis 7 jours : effacées chaque jour (ADR 007).
Schedule::command('lacrue:purge-pending')
    ->dailyAt('04:00')
    ->timezone((string) config('lacrue.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Envois planifiés (T22) : chaque minute, les éditions dont l'heure est arrivée.
Schedule::command('lacrue:send-due')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();

// Reconfirmation (T36, ADR 018) : pauses faute de réponse (et dernier message), effacements
// après la pause. Avant les premiers envois de la journée (6 h au plus tôt).
Schedule::command('lacrue:reconfirmations')
    ->dailyAt('05:00')
    ->timezone((string) config('lacrue.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Envois en échec : ils gardent l'adresse et les liens personnels ; effacés au bout de 7 jours (vie privée).
Schedule::command('queue:prune-failed', ['--hours' => (int) config('lacrue.send.failed_retention_hours', 168)])
    ->dailyAt('04:30')
    ->timezone((string) config('lacrue.timezone'))
    ->onOneServer();

// Éditions envoyées depuis plus de 90 jours : effacées (vie privée).
Schedule::command('lacrue:purge-editions')
    ->dailyAt('04:15')
    ->timezone((string) config('lacrue.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Liens comptés : effacés après 365 jours (vie privée).
Schedule::command('lacrue:purge-links')
    ->dailyAt('04:50')
    ->timezone((string) config('lacrue.timezone'))
    ->onOneServer();

// Jours de rebond temporaire (T35) : effacés au-delà de la fenêtre de 30 jours.
Schedule::command('lacrue:purge-soft-bounces')
    ->dailyAt('04:40')
    ->timezone((string) config('lacrue.timezone'))
    ->onOneServer();

// Retours des testeurs : effacés après 180 jours (vie privée).
Schedule::command('lacrue:purge-feedback')
    ->dailyAt('04:45')
    ->timezone((string) config('lacrue.timezone'))
    ->onOneServer();

// Journal des modifications (ADR 014) : effacé après un an.
Schedule::command('lacrue:purge-admin-changes')
    ->dailyAt('04:50')
    ->timezone((string) config('lacrue.timezone'))
    ->onOneServer();

// Désinscriptions par email (ADR 011) : boîte relevée toutes les heures.
Schedule::command('lacrue:process-unsubscribe-mail')
    ->hourly()
    ->withoutOverlapping(30)
    ->onOneServer();

// Cache en base : entrées expirées effacées (empreintes d'IP des limites de débit, vie privée).
Schedule::command('lacrue:purge-cache')
    ->hourly()
    ->onOneServer();

// Jetons OAuth du serveur MCP (ADR 015) : jetons et codes révoqués, ou expirés depuis plus de 31 jours
// (au-delà des 30 jours de renouvellement, pour ne jamais couper un accès encore valable).
Schedule::command('passport:purge', ['--hours' => 744])
    ->dailyAt('04:55')
    ->timezone((string) config('lacrue.timezone'))
    ->onOneServer();
