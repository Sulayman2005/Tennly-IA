#!/bin/bash
# Lancé automatiquement chaque jour par cron (voir crontab -l) : va
# chercher/rafraîchit les photos (en tenue de sport, Wikimedia Commons) de tous les joueurs actuellement
# dans la table `player`, y compris les nouveaux ajoutés entre-temps par
# import_upcoming_matches.py (lui-même basé sur LiveTennisAPI, l'API
# payante). Idempotent, ne touche que player.photo_url — voir
# ml-service/import_player_photos_sport.py (20/11/2026 ; remplace
# import_player_photos_wikipedia.py, qui prenait aussi des photos de ville).
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 import_player_photos_sport.py"

# Détourage des photos pour l'écran "versus" (18/11/2026). Un échec ici ne
# doit pas faire échouer l'import des photos : le site retombe sur la photo
# normale quand le détourage manque.
bash /home/ubuntu/tennly/scripts/make_cutouts.sh || echo "Détourage des photos : échec (voir ci-dessus)"
