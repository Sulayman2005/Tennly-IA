#!/bin/bash
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly || exit 1

LOG="/home/ubuntu/tennly/ml-service/logs/cron_vps.log"
mkdir -p /home/ubuntu/tennly/ml-service/logs

echo "----------------------------------------" >> "$LOG"
date >> "$LOG"

echo "--- update_match_results.py ---" >> "$LOG"
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app python3 ml-service/update_match_results.py >> "$LOG" 2>&1

echo "--- import_upcoming_matches.py ---" >> "$LOG"
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app python3 ml-service/import_upcoming_matches.py >> "$LOG" 2>&1

echo "Terminé." >> "$LOG"
