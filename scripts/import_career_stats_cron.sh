#!/bin/bash
# Lancé automatiquement une fois par semaine par cron (voir crontab -l) :
# rafraîchit player_career_stats avec le VRAI palmarès carrière
# (service/retour, victoires par surface...) de TOUS les joueurs de la
# table `player`, via LiveTennisAPI (voir
# ml-service/import_career_stats_livetennisapi.py) — un appel API par
# joueur (~1 seconde entre chaque), donc volontairement hebdomadaire plutôt
# que quotidien pour rester large sous le quota du palier Basic
# LiveTennisAPI. N'écrit jamais de DELETE, uniquement des INSERT/UPDATE
# ciblés sur player_career_stats — sans risque à relancer.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 import_career_stats_livetennisapi.py"
