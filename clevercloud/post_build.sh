#!/bin/bash
# Fin de build Clever Cloud (CC_POST_BUILD_HOOK) : base à jour, données de départ au premier déploiement, caches.
set -euo pipefail
php artisan migrate --force
php artisan lacrue:install
php artisan optimize
