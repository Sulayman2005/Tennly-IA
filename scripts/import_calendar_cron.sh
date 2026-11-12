#!/bin/bash
# Lancé automatiquement par cron (voir crontab -l) : met à jour le calendrier
# des grandes compétitions (Grands Chelems, Masters 1000, ATP Finals) depuis
# la page Wikipédia « <année> ATP Tour » — voir
# App\Command\ImportTournamentCalendarCommand. Sans risque à relancer : un
# résultat suspect n'écrase jamais l'ancien calendrier, et seules les
# compétitions terminées depuis plus de 30 jours sont supprimées.
# Une exécution par semaine suffit (le calendrier ATP bouge très rarement).
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T -w /var/www/html/backend app php bin/console app:import-tournament-calendar
