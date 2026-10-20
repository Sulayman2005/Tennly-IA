#!/bin/bash
# Lancé automatiquement chaque nuit par cron (voir crontab -l) : remplit
# player_head_to_head avec les VRAIS face-à-face LiveTennisAPI pour les
# paires de joueurs actuellement programmées (voir
# ml-service/enrich_head_to_head_livetennisapi.py). Alimente l'axe "H2H" du
# comparateur de joueurs. N'écrit jamais de DELETE, uniquement des
# INSERT/UPDATE ciblés sur player_head_to_head — sans risque à relancer
# chaque nuit. Volontairement programmé APRÈS import_matches_cron.sh (voir
# crontab -l) : les nouveaux matchs programmés cette nuit-là sont ainsi
# immédiatement couverts, sans attendre un jour de plus.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 enrich_head_to_head_livetennisapi.py"
