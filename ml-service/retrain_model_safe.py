#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Enrobe train_model.py pour permettre un ré-entraînement périodique AUTOMATIQUE
sans risque pour la production (20/10/2026).

Pourquoi ce wrapper : train_model.py écrase TOUJOURS ml-service/model/
(tennis_model.json, feature_columns.json, metadata.json), même quand le
nouveau modèle n'est pas meilleur que la formule Elo actuelle — il se
contente d'un message d'avertissement dans sa sortie, mais sauvegarde quand
même (voir son en-tête : "jamais de `fais-moi confiance`, toujours une trace
vérifiable" — la trace, pas un refus automatique). C'est le comportement
voulu pour un lancement manuel (on lit la sortie, on juge), mais dangereux
pour un cron : une nuit de mauvaise chance sur les données dégraderait les
pronostics en production SANS que personne ne s'en rende compte.

Ce script :
  1. Sauvegarde l'ancien modèle (si un existe) dans model/_previous/.
  2. Lance train_model.py tel quel, sans y toucher.
  3. Compare le nouveau modèle à l'ancien (log loss) ET à la formule Elo
     (déjà calculé par train_model.py, champ "better_than_baseline").
  4. Si le nouveau modèle est moins bon que l'ancien OU ne bat pas la
     formule Elo, restaure l'ancien modèle — aucun changement net sur
     disque, donc rien à committer.
  5. Sinon, laisse le nouveau modèle en place — c'est au script appelant
     (scripts/retrain_model_cron.sh, côté hôte) de détecter via `git diff`
     que les fichiers ont changé et de committer/pousser.

Usage :
    cd ml-service
    python3 retrain_model_safe.py
"""
import json
import shutil
import subprocess
import sys
from pathlib import Path

SCRIPT_DIR = Path(__file__).resolve().parent
MODEL_DIR = SCRIPT_DIR / "model"
BACKUP_DIR = MODEL_DIR / "_previous"
FILES = ["tennis_model.json", "feature_columns.json", "metadata.json"]
# calibration.json (30/10/2026, recalibration des probabilites, voir
# train_model.py/model_inference.py) : OPTIONNEL, a la difference des
# fichiers ci-dessus -- peut ne pas encore exister avant un premier
# entrainement recalibre. Toujours suivi a part : s_il n_existait PAS
# avant cette tentative (donc pas de sauvegarde), il faut le SUPPRIMER en
# cas de rejet plutot que le laisser trainer, sinon model_inference.py
# continue d_appliquer le mapping de calibration d_un entrainement REJETE
# a l_ancien modele restaure (incident du 29/10/2026 : l_ancien modele
# s_est retrouve servi a travers le mapping du nouveau modele, pourtant
# rejete).
OPTIONAL_FILES = ["calibration.json"]


def load_metadata(path):
    if not path.exists():
        return None
    return json.loads(path.read_text(encoding="utf-8"))


def restore_backup():
    for name in FILES:
        backup = BACKUP_DIR / name
        if backup.exists():
            shutil.copy2(backup, MODEL_DIR / name)
    for name in OPTIONAL_FILES:
        backup = BACKUP_DIR / name
        current = MODEL_DIR / name
        if backup.exists():
            shutil.copy2(backup, current)
        elif current.exists():
            # N'existait pas avant cette tentative -> ne pas le laisser
            # trainer (voir le commentaire sur OPTIONAL_FILES plus haut).
            current.unlink()


def main():
    old_metadata = load_metadata(MODEL_DIR / "metadata.json")

    if old_metadata is not None:
        BACKUP_DIR.mkdir(exist_ok=True)
        for name in FILES + OPTIONAL_FILES:
            src = MODEL_DIR / name
            backup = BACKUP_DIR / name
            if src.exists():
                shutil.copy2(src, backup)
            elif backup.exists():
                # Garde la sauvegarde fidele a l'etat actuel meme pour un
                # fichier optionnel qui n'existe plus (voir OPTIONAL_FILES).
                backup.unlink()
        old_log_loss = old_metadata["metrics"]["model"]["log_loss"]
        print(f"Ancien modèle sauvegardé dans {BACKUP_DIR}/ (log loss actuel : {old_log_loss:.4f}).")
    else:
        old_log_loss = None
        print("Aucun modèle existant à sauvegarder (premier entraînement).")

    print("\nLancement de train_model.py…\n")
    result = subprocess.run([sys.executable, str(SCRIPT_DIR / "train_model.py")], cwd=SCRIPT_DIR)

    if result.returncode != 0:
        print(f"\nÉCHEC : train_model.py a terminé avec le code {result.returncode}.", file=sys.stderr)
        if old_metadata is not None:
            print("Restauration de l'ancien modèle par précaution…")
            restore_backup()
            print("Ancien modèle restauré — aucun changement en production.")
        sys.exit(1)

    new_metadata = load_metadata(MODEL_DIR / "metadata.json")
    if new_metadata is None:
        print("\nÉCHEC : train_model.py s'est terminé sans erreur mais sans produire metadata.json "
              "— abandon sans rien changer.", file=sys.stderr)
        if old_metadata is not None:
            restore_backup()
        sys.exit(1)

    new_log_loss = new_metadata["metrics"]["model"]["log_loss"]
    better_than_baseline = bool(new_metadata.get("better_than_baseline", False))
    regressed = old_log_loss is not None and new_log_loss > old_log_loss

    print(f"\nNouveau modèle : log loss = {new_log_loss:.4f}"
          + (f" (ancien : {old_log_loss:.4f})" if old_log_loss is not None else " (aucun ancien modèle)")
          + f", meilleur que la formule Elo : {better_than_baseline}.")

    if regressed or not better_than_baseline:
        reasons = []
        if regressed:
            reasons.append("moins bon que l'ancien modèle")
        if not better_than_baseline:
            reasons.append("pas meilleur que la formule Elo actuelle")
        print(f"\n=> Nouveau modèle REJETÉ ({', '.join(reasons)}) — restauration de l'ancien modèle.")
        if old_metadata is not None:
            restore_backup()
            print("Ancien modèle restauré — aucun changement en production.")
        else:
            print("Aucun ancien modèle à restaurer — le nouveau modèle reste en place "
                  "malgré tout (c'est mieux que rien pour un premier entraînement).")
    else:
        print("\n=> Nouveau modèle ACCEPTÉ et déployé en production.")


if __name__ == "__main__":
    main()
