#!/bin/bash
# Worker de la file d'envoi (CC_WORKER_COMMAND). Il s'arrête de lui-même toutes les heures pour libérer
# la mémoire : CC_WORKER_RESTART=always le relance aussitôt.
set -euo pipefail
exec php artisan queue:work --sleep=3 --tries=3 --max-time=3600
