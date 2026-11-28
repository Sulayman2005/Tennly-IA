#!/bin/bash
# Lancé automatiquement chaque nuit par cron (voir crontab -l) : clôture les
# matchs à venir dont l'heure prévue est déjà passée, en récupérant leur
# vrai résultat sur LiveTennisAPI (voir ml-service/update_match_results.py).
# N'écrit jamais de DELETE ni de nouvelle ligne, uniquement des UPDATE
# ciblés (status/winner_id/score_text) sur des matchs déjà en base — sans
# risque à relancer chaque nuit, y compris une nuit sans aucun match à
# clôturer. Volontairement programmé APRÈS import_matches_cron.sh (3h30,
# voir crontab -l) : on importe d'abord les nouveaux matchs à venir, puis on
# clôture ceux déjà joués — et AVANT import_photos_cron.sh (4h), qui n'a de
# toute façon aucun rapport avec cette étape.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 update_match_results.py"
