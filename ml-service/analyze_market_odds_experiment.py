#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Teste, avec les VRAIES données accumulées en production depuis l'activation
du palier Pro LiveTennisAPI (21/10/2026), si la feature "cote du marché"
(prediction.market_odds_favorite / value_edge) améliore réellement nos
pronostics — même philosophie que train_model.py/retrain_model_safe.py :
jamais de "fais-moi confiance", toujours une trace vérifiable.

Pourquoi un script séparé de train_model.py : train_model.py s'entraîne sur
un historique ATP/WTA téléchargé (8 ans, voir import_real_data.fetch_history)
qui ne contient AUCUNE cote de marché (c'est un jeu de données de résultats
de matchs, pas de cotes de bookmaker) — il est donc structurellement
impossible d'évaluer l'apport des cotes sur ce jeu de données. La SEULE
source de vérité pour "les cotes aident-elles ?" est notre propre table
`prediction`, où market_odds_favorite n'est rempli que depuis 5 jours.

Ce script :
  1. Lit, en lecture seule, tous les pronostics dont (a) on a capturé une
     vraie cote de marché AVANT le début du match (market_odds_favorite
     non NULL) ET (b) le match a un résultat connu aujourd'hui
     (tennis_match.status IN ('finished','walkover') ET winner_id non NULL).
  2. Pour cet échantillon, compare — sur l'unique question "le favori a-t-il
     gagné ?" — trois façons de prédire :
       - notre modèle seul (probability_favorite)
       - le marché seul (market_odds_favorite)
       - un mélange des deux (moyenne pondérée, plusieurs poids testés)
     avec les 3 mêmes métriques que train_model.py (précision, log loss,
     score de Brier).
  3. Regarde aussi si value_edge (notre proba - la cote du marché) est
     corrélé à un avantage réel (le favori gagne-t-il plus souvent quand
     on est OBJECTIVEMENT plus confiant que le marché sur lui ?).
  4. Enregistre tout (échantillon compris, pour audit) dans
     logs/market_odds_experiment_<horodatage>.json.

ATTENTION taille d'échantillon : avec seulement ~5 jours de collecte, `n`
sera probablement très petit (quelques dizaines de matchs au plus) — le
script l'affiche en toutes lettres et refuse de conclure si n est trop
faible pour que les métriques soient autre chose que du bruit statistique.
Objectif de ce premier lancement : CALIBRER la suite (combien de temps
encore attendre, est-ce que le signal va dans le bon sens), pas trancher
définitivement.

Usage (depuis le conteneur app, même pattern que les autres scripts) :
    cd ml-service
    python3 analyze_market_odds_experiment.py
"""
import json
import math
import sys
import urllib.parse
from datetime import datetime
from pathlib import Path

try:
    import pymysql
except ImportError:
    raise SystemExit("Le module 'pymysql' est requis (déjà utilisé par les autres scripts ml-service).")

SCRIPT_DIR = Path(__file__).resolve().parent
LOGS_DIR = SCRIPT_DIR / "logs"

# Seuil arbitraire mais raisonnable : en dessous, le ratio signal/bruit est
# trop faible pour que log loss / Brier sur cet échantillon veuillent dire
# quoi que ce soit (un seul match surprise peut faire basculer le résultat).
MIN_SAMPLE_FOR_VERDICT = 30


def load_env_local():
    path = SCRIPT_DIR / ".env.local"
    if not path.exists():
        raise SystemExit(
            f"Fichier manquant : {path}\n"
            "Doit contenir DATABASE_URL (même fichier que les autres scripts ml-service)."
        )
    values = {}
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, value = line.partition("=")
        values[key.strip()] = value.strip().strip('"').strip("'")
    if not values.get("DATABASE_URL"):
        raise SystemExit(f"Il manque DATABASE_URL dans {path}")
    return values


def parse_database_url(database_url):
    parsed = urllib.parse.urlparse(database_url)
    return {
        "host": parsed.hostname or "127.0.0.1",
        "port": parsed.port or 3306,
        "user": parsed.username or "root",
        "password": parsed.password or "",
        "database": parsed.path.lstrip("/").split("?")[0],
    }


def fetch_resolved_predictions(conn):
    """Pronostics avec une vraie cote de marché capturée AVANT le match
    (market_odds_favorite non NULL) ET un résultat connu aujourd'hui."""
    with conn.cursor(pymysql.cursors.DictCursor) as cur:
        cur.execute(
            "SELECT p.id AS prediction_id, p.match_id, p.favorite_player_id, "
            "p.probability_favorite, p.market_odds_favorite, p.value_edge, "
            "p.computed_at, p.odds_captured_at, m.winner_id, m.status, m.scheduled_at "
            "FROM prediction p "
            "JOIN tennis_match m ON m.id = p.match_id "
            "WHERE p.market_odds_favorite IS NOT NULL "
            "AND m.status IN ('finished', 'walkover') "
            "AND m.winner_id IS NOT NULL"
        )
        return cur.fetchall()


# ---------------------------------------------------------------------------
# Mêmes métriques que train_model.py (recopiées ici pour que ce script
# tourne seul, sans dépendre d'un import qui exige xgboost installé).
# ---------------------------------------------------------------------------

def accuracy(y_true, y_pred_proba):
    correct = sum(1 for yt, yp in zip(y_true, y_pred_proba) if (float(yp) >= 0.5) == bool(yt))
    return float(correct / len(y_true))


def log_loss(y_true, y_pred_proba, eps=1e-15):
    total = 0.0
    for yt, yp in zip(y_true, y_pred_proba):
        p = min(max(float(yp), eps), 1 - eps)
        total += -(yt * math.log(p) + (1 - yt) * math.log(1 - p))
    return float(total / len(y_true))


def brier_score(y_true, y_pred_proba):
    return float(sum((float(yp) - yt) ** 2 for yt, yp in zip(y_true, y_pred_proba)) / len(y_true))


def metrics_row(name, y_true, y_pred_proba):
    return {
        "name": name,
        "n": len(y_true),
        "accuracy": accuracy(y_true, y_pred_proba),
        "log_loss": log_loss(y_true, y_pred_proba),
        "brier_score": brier_score(y_true, y_pred_proba),
    }


def print_table(rows):
    print(f"{'':<28}{'n':>6}{'Précision':>12}{'Log loss':>12}{'Brier':>12}")
    for r in rows:
        print(f"{r['name']:<28}{r.get('n', ''):>6}{r['accuracy']:>12.4f}{r['log_loss']:>12.4f}{r['brier_score']:>12.4f}")


def main():
    env = load_env_local()
    db_kwargs = parse_database_url(env["DATABASE_URL"])
    conn = pymysql.connect(**db_kwargs, charset="utf8mb4")
    try:
        rows = fetch_resolved_predictions(conn)
    finally:
        conn.close()

    n = len(rows)
    print(f"{n} pronostic(s) avec cote de marché connue AVANT le match ET résultat final connu.\n")
    print(
        "ATTENTION : avant le correctif anti-fuite du 26/10/2026 dans "
        "enrich_market_odds_livetennisapi.py (filtre m.scheduled_at > NOW()), certaines "
        "cotes de ce lot ont pu être rafraîchies APRÈS le début du match (le statut "
        "'scheduled' pouvait rester jusqu'à ~24h après le coup d'envoi) — ce qui gonflerait "
        "artificiellement la précision du marché ci-dessous. Ne tirer de conclusion ferme "
        "qu'avec des données collectées depuis ce correctif.\n"
    )

    if n == 0:
        print("Aucune donnée exploitable pour l'instant — revenir dans quelques jours.")
        return

    # odds_captured_at (29/10/2026, voir Prediction::$oddsCapturedAt) :
    # "propre" = capturée APRÈS l'ajout de cet horodatage ET strictement
    # avant le coup d'envoi du match -- la SEULE façon de savoir qu'une
    # cote n'a pas pu être polluée par le bug anti-fuite corrigé le
    # 26/10/2026. Toute ligne sans odds_captured_at (capturée avant cet
    # ajout) reste comptée comme "héritée" : ni fiable ni rejetée, juste
    # pas vérifiable -- voir le message ATTENTION ci-dessus.
    clean_rows = [
        r for r in rows
        if r["odds_captured_at"] is not None
        and r["scheduled_at"] is not None
        and r["odds_captured_at"] < r["scheduled_at"]
    ]
    print(f"Dont {len(clean_rows)}/{n} capturées proprement et vérifiables (odds_captured_at "
          f"renseigné ET antérieur au coup d'envoi) -- les autres sont héritées d'avant cet "
          f"horodatage, donc non vérifiables (ni fiables ni à rejeter, juste invérifiables).")
    if len(clean_rows) < MIN_SAMPLE_FOR_VERDICT:
        print(f"=> Pas encore assez de données VÉRIFIABLES ({len(clean_rows)} < "
              f"{MIN_SAMPLE_FOR_VERDICT}) pour recalculer le tableau ci-dessous sur ce "
              f"sous-ensemble propre uniquement -- le tableau qui suit reste sur "
              f"l'échantillon complet (hérité inclus), À NE PAS encore utiliser pour décider.\n")
    else:
        print(f"=> Assez de données vérifiables : relance ce script en modifiant temporairement "
              f"`rows = fetch_resolved_predictions(conn)` pour ne garder que les lignes propres "
              f"avant de conclure.\n")

    y_true = [1 if r["favorite_player_id"] == r["winner_id"] else 0 for r in rows]
    model_proba = [float(r["probability_favorite"]) for r in rows]
    market_proba = [float(r["market_odds_favorite"]) for r in rows]

    print(f"Taux de victoire réel du favori sur cet échantillon : {sum(y_true) / n:.4f} "
          f"({sum(y_true)}/{n})\n")

    results = [
        metrics_row("Notre modèle seul", y_true, model_proba),
        metrics_row("Marché seul", y_true, market_proba),
    ]

    # Mélange modèle/marché à plusieurs poids — purement descriptif sur un
    # aussi petit échantillon (pas de split train/test ici, n est trop petit
    # pour se le permettre), sert à voir la TENDANCE, pas à choisir un poids
    # définitif.
    best_blend = None
    for w in (0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9):
        blend_proba = [w * m + (1 - w) * mk for m, mk in zip(model_proba, market_proba)]
        row = metrics_row(f"Mélange {w:.1f}×modèle+{1 - w:.1f}×marché", y_true, blend_proba)
        results.append(row)
        if best_blend is None or row["log_loss"] < best_blend["log_loss"]:
            best_blend = row

    print_table(results)

    print(f"\nMeilleur mélange sur cet échantillon : {best_blend['name']} "
          f"(log loss {best_blend['log_loss']:.4f}).")

    model_ll = results[0]["log_loss"]
    market_ll = results[1]["log_loss"]
    blend_ll = best_blend["log_loss"]

    # value_edge : le favori gagne-t-il plus souvent quand on est
    # OBJECTIVEMENT plus confiant que le marché sur lui (value_edge > 0) ?
    pos_edge = [yt for yt, r in zip(y_true, rows) if r["value_edge"] is not None and float(r["value_edge"]) > 0]
    neg_edge = [yt for yt, r in zip(y_true, rows) if r["value_edge"] is not None and float(r["value_edge"]) <= 0]
    print("\n--- value_edge (notre proba - cote du marché) ---")
    if pos_edge:
        print(f"value_edge > 0 (plus confiants que le marché) : favori gagne {sum(pos_edge)}/{len(pos_edge)} "
              f"({sum(pos_edge) / len(pos_edge):.4f})")
    if neg_edge:
        print(f"value_edge <= 0 (moins confiants que le marché) : favori gagne {sum(neg_edge)}/{len(neg_edge)} "
              f"({sum(neg_edge) / len(neg_edge):.4f})")

    print(f"\n{'=' * 70}")
    if n < MIN_SAMPLE_FOR_VERDICT:
        print(
            f"ÉCHANTILLON TROP PETIT (n={n} < {MIN_SAMPLE_FOR_VERDICT}) POUR CONCLURE.\n"
            "Ces chiffres sont indicatifs — un seul match surprise peut tout changer à "
            "cette taille. On relance ce script dans quelques jours avec plus de données "
            "avant de décider d'intégrer (ou non) la cote de marché au modèle."
        )
    elif blend_ll < model_ll and blend_ll < market_ll:
        print(
            "=> Le MÉLANGE modèle+marché bat à la fois notre modèle seul et le marché seul "
            "sur cet échantillon : la cote de marché apporte un signal complémentaire. "
            "Prochaine étape : l'intégrer comme feature d'entraînement dans train_model.py."
        )
    elif market_ll < model_ll:
        print(
            "=> Le marché seul bat notre modèle seul sur cet échantillon : signal à prendre "
            "au sérieux, mais à confirmer avec plus de données avant de changer la prod."
        )
    else:
        print(
            "=> Sur cet échantillon, la cote de marché n'apporte pas d'amélioration nette. "
            "À reconfirmer avec plus de données avant de refermer la piste."
        )
    print(f"{'=' * 70}")

    LOGS_DIR.mkdir(exist_ok=True)
    out_path = LOGS_DIR / f"market_odds_experiment_{datetime.now().strftime('%Y%m%d_%H%M%S')}.json"
    out_path.write_text(
        json.dumps(
            {
                "generated_at": datetime.now().isoformat(),
                "n": n,
                "min_sample_for_verdict": MIN_SAMPLE_FOR_VERDICT,
                "results": results,
                "best_blend": best_blend,
                "value_edge_positive": {"n": len(pos_edge), "favorite_win_rate": (sum(pos_edge) / len(pos_edge)) if pos_edge else None},
                "value_edge_negative": {"n": len(neg_edge), "favorite_win_rate": (sum(neg_edge) / len(neg_edge)) if neg_edge else None},
                "sample": [
                    {
                        "prediction_id": r["prediction_id"],
                        "match_id": r["match_id"],
                        "probability_favorite": float(r["probability_favorite"]),
                        "market_odds_favorite": float(r["market_odds_favorite"]),
                        "value_edge": float(r["value_edge"]) if r["value_edge"] is not None else None,
                        "favorite_won": yt,
                        "status": r["status"],
                    }
                    for r, yt in zip(rows, y_true)
                ],
            },
            indent=2,
            ensure_ascii=False,
        ),
        encoding="utf-8",
    )
    print(f"\nTrace complète enregistrée dans {out_path}")


if __name__ == "__main__":
    main()
