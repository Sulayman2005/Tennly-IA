#!/bin/bash
# Détoure les photos des joueurs (fond enlevé) pour l'écran "versus" —
# voir ml-service/make_player_cutouts.py. Tourne dans un conteneur Python
# séparé : rembg/onnxruntime ne sont PAS ajoutés à l'image de prod. Le
# premier lancement installe rembg dans ml-service/.venv-cutout et télécharge
# le modèle (~170 Mo) dans ml-service/.u2net ; les suivants sont rapides.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly
docker run --rm \
  -v /home/ubuntu/tennly:/w \
  -w /w/ml-service \
  -e U2NET_HOME=/w/ml-service/.u2net \
  -e FORCE="${FORCE:-0}" \
  -e PYTHONUNBUFFERED=1 \
  python:3.12-slim bash -lc '
    if [ ! -x .venv-cutout/bin/python ]; then
      python -m venv .venv-cutout
      .venv-cutout/bin/pip install --no-cache-dir "rembg[cpu]" pillow
    fi
    .venv-cutout/bin/python make_player_cutouts.py
  '
