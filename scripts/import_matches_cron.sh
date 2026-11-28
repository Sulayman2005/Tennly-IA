#!/bin/bash
# Lancé automatiquement chaque nuit par cron (voir crontab -l) : importe les
# nouveaux matchs à venir ATP + WTA depuis LiveTennisAPI (l'API payante) et
# rafraîchit l'Elo/l'instantané quotidien de tous les joueurs connus. Conçu
# pour tourner seul (voir l'en-tête de import_upcoming_matches.py) — n'écrit
# jamais de DELETE, uniquement des INSERT/UPDATE ciblés, donc sans risque à
# relancer chaque nuit. Volontairement programmé AVANT le script photos (voir
# crontab -l) : les nouveaux joueurs ajoutés ici récupèrent leur photo la
# même nuit, sans attendre un jour de plus.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 import_upcoming_matches.py"
