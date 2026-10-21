#!/bin/bash
# Lancé automatiquement toutes les heures par cron (voir crontab -l) :
# rafraîchit prediction.market_odds_favorite / value_edge avec les VRAIES
# cotes du marché LiveTennisAPI (palier Pro) pour les matchs actuellement
# programmés (voir ml-service/enrich_market_odds_livetennisapi.py).
# Contrairement au H2H (qui change rarement, rafraîchi une fois par nuit),
# les cotes évoluent en continu jusqu'au coup d'envoi — d'où une
# planification plus fréquente. N'écrit jamais de DELETE, uniquement des
# UPDATE ciblés par id sur prediction, et ignore tout marché qui n'est pas
# "active" (voir le commentaire dans fetch_market_odds) — sans risque à
# relancer toutes les heures.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 enrich_market_odds_livetennisapi.py"
