#!/bin/bash
# Agent IA de référencement (25/11/2026) : rédige et publie chaque jour
# 3 pages (avant-matchs, fiches joueurs, guides de tournois) sous
# https://tennly.fr/analyses, à partir des seules données réelles en base —
# voir App\Command\GenerateSeoPagesCommand côté backend.
#
# À programmer APRÈS import_matches_cron.sh (les matchs du jour doivent être
# en base). Exemple de ligne crontab (8 h, heure du serveur) :
#   0 8 * * * /home/ubuntu/tennly/scripts/generate_seo_pages_cron.sh >> /home/ubuntu/tennly/ml-service/logs/seo_agent.log 2>&1
#
# Nécessite ANTHROPIC_API_KEY dans .env.prod. Sans danger à relancer : un
# sujet déjà traité n'est jamais régénéré.
#
# Les nouvelles pages restent en noindex jusqu'à validation :
#   php bin/console app:seo-pages:review                 (liste)
#   php bin/console app:seo-pages:review --approve <slug> (valide)
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
date
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T -w /var/www/html/backend app php bin/console app:generate-seo-pages --limit=3
