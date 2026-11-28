#!/bin/bash -l
# Planificateur Laravel, chaque minute (clevercloud/cron.json).
# « bash -l » charge les variables d'environnement de l'application : le cron de Clever Cloud n'en a aucune.
set -euo pipefail
cd "$APP_HOME"
php artisan schedule:run
