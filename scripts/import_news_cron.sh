#!/bin/bash
# Lancé automatiquement par cron (voir crontab -l) : importe les dernières
# actualités tennis depuis de vrais flux RSS publics (L'Équipe, Le Figaro,
# RFI, France Info — voir App\Command\ImportTennisNewsCommand côté backend)
# et purge les articles de plus de 30 jours. Même principe que
# import_matches_cron.sh : conçu pour tourner seul, aucun DELETE hors purge
# volontaire par ancienneté, donc sans risque à relancer régulièrement.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T -w /var/www/html/backend app php bin/console app:import-tennis-news
