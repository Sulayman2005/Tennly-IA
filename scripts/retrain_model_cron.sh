#!/bin/bash
# Lancé automatiquement une fois par semaine par cron (voir crontab -l) :
# ré-entraîne le modèle XGBoost sur l'historique le plus récent (voir
# ml-service/train_model.py), via le wrapper de sécurité
# ml-service/retrain_model_safe.py qui sauvegarde l'ancien modèle et le
# restaure automatiquement si le nouveau est moins bon (log loss) ou ne bat
# pas la formule Elo actuelle — jamais de dégradation silencieuse des
# pronostics en production (20/10/2026).
#
# Les fichiers du modèle (ml-service/model/tennis_model.json,
# feature_columns.json, metadata.json) sont suivis par git : ce script ne
# commit/push QUE si le wrapper a effectivement accepté un nouveau modèle
# (donc que `git diff` les montre modifiés) — en cas de rejet/restauration,
# aucun changement net sur disque, donc rien à committer.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
cd /home/ubuntu/tennly

docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app bash -lc "cd ml-service && python3 retrain_model_safe.py"

MODEL_FILES="ml-service/model/tennis_model.json ml-service/model/feature_columns.json ml-service/model/metadata.json"

if git diff --quiet -- $MODEL_FILES; then
    echo "Aucun changement net sur le modèle (rejeté/restauré, ou déjà à jour) — rien à committer."
else
    SUMMARY=$(python3 -c "
import json
m = json.load(open('ml-service/model/metadata.json', encoding='utf-8'))
mm, eb = m['metrics']['model'], m['metrics']['elo_baseline']
print(f\"précision {mm['accuracy']:.4f} (Elo seul : {eb['accuracy']:.4f}), log loss {mm['log_loss']:.4f}, entraîné sur {m['n_train']} exemples\")
")
    git add $MODEL_FILES
    git commit -m "chore(ml): ré-entraînement hebdomadaire du modèle — ${SUMMARY}

Commit automatique (scripts/retrain_model_cron.sh) : le nouveau modèle a
été accepté par ml-service/retrain_model_safe.py (meilleur que l'ancien
modèle et que la formule Elo actuelle sur le jeu de test du jour).

Co-Authored-By: Claude Sonnet 5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_011BdzueEjfXwhbFdPQCbpg1"
    git push
    echo "Nouveau modèle committé et poussé : ${SUMMARY}"
fi
