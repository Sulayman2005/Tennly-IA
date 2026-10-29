#!/usr/bin/env python3
"""
Enrichit/rafraîchit prediction.market_odds_favorite et prediction.value_edge
avec les VRAIES cotes du marché (LiveTennisAPI, PALIER PRO, endpoint
/markets/{matchId}/prices) pour tous les matchs actuellement programmés
("scheduled") sur le site.

Pourquoi un script séparé plutôt que de tout faire dans
import_upcoming_matches.py : les cotes d'un match ne sont souvent pas
encore mappées plusieurs jours avant le coup d'envoi (voir has_market sur
/matches), et elles évoluent ensuite jusqu'au début du match — même schéma
que enrich_head_to_head_livetennisapi.py (séparé pour la même raison :
une donnée qui se rafraîchit dans le temps, pas une donnée figée au moment
de la génération du pronostic). À relancer régulièrement (toutes les
heures par exemple, voir AUTOMATISATION.md) pendant que les matchs sont
encore à venir — plus un match approche, plus il a de chances d'avoir un
marché mappé.

Ce script :
  - Lit les paires (match, pronostic) depuis `tennis_match` JOIN `prediction`
    (lecture seule sur ces deux tables, sauf la mise à jour ciblée
    ci-dessous).
  - N'écrit QUE dans `prediction.market_odds_favorite` et
    `prediction.value_edge` (UPDATE ciblé par id, jamais de DELETE/INSERT).
  - Si aucune cote n'est trouvée pour un match (marché pas encore mappé,
    palier Pro pas encore actif, etc.), laisse la valeur existante
    inchangée plutôt que d'écraser une cote déjà connue par NULL.

IMPORTANT (21/10/2026) : nécessite le palier PRO de LiveTennisAPI (le
palier Basic actuel ne donne pas accès à /markets) — voir
https://livetennisapi.com/, rubrique tarifs. Tant que l'abonnement n'est
pas mis à niveau, ce script tourne sans erreur mais ne trouve aucune cote
(tous les appels renvoient 403, traités comme "aucun marché", voir
fetch_market_odds ci-dessous) : c'est le comportement attendu, pas un bug.

ATTENTION aussi : la documentation publique LiveTennisAPI ne publie pas le
détail des champs de l'objet "price" — voir l'avertissement détaillé dans
fetch_market_odds() plus bas, et le fichier logs/odds_raw_sample.json
(créé automatiquement à la première réponse exploitable) à relire pour
confirmer/corriger _extract_side_probabilities() dès que le palier Pro est
actif.

Utilisation :
    cd ml-service
    python3 enrich_market_odds_livetennisapi.py

Prérequis : LIVETENNIS_API_KEY et DATABASE_URL dans ml-service/.env.local
(le même fichier qu'utilisent déjà les autres scripts de ce dossier).
"""

import json
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

try:
    import pymysql
except ImportError:
    sys.exit(
        "Le module 'pymysql' n'est pas installé. Lance : pip install pymysql "
        "(ou pip3 install pymysql --break-system-packages selon ton environnement)."
    )

SCRIPT_DIR = Path(__file__).resolve().parent
LOG_DIR = SCRIPT_DIR / "logs"
LIVETENNISAPI_BASE = "https://api.livetennisapi.com/api/public/v1"

# Marge confortable sous la limite de débit du palier Pro LiveTennisAPI
# (300/min) — même principe que DELAY_BETWEEN_H2H_CALLS_SECONDS dans
# import_upcoming_matches.py et enrich_head_to_head_livetennisapi.py.
DELAY_BETWEEN_CALLS_SECONDS = 1.0


def load_env_local():
    """Même format que les autres scripts de ce dossier (voir
    import_upcoming_matches.py::load_env_local)."""
    path = SCRIPT_DIR / ".env.local"
    if not path.exists():
        raise SystemExit(
            f"Fichier manquant : {path}\n"
            "Doit déjà exister (utilisé par import_upcoming_matches.py) avec "
            "LIVETENNIS_API_KEY et DATABASE_URL."
        )
    values = {}
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, value = line.partition("=")
        values[key.strip()] = value.strip().strip('"').strip("'")
    missing = [k for k in ("LIVETENNIS_API_KEY", "DATABASE_URL") if not values.get(k)]
    if missing:
        raise SystemExit(f"Il manque {', '.join(missing)} dans {path}")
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


def fetch_scheduled_predictions(conn):
    """Un pronostic par match PAS ENCORE COMMENCÉ, avec de quoi calculer
    market_odds_favorite/value_edge : quel joueur est le favori selon NOTRE
    modèle (favorite_player_id), avec quelle probabilité
    (probability_favorite), et l'id du match côté LiveTennisAPI
    (external_ref = "livetennisapi:<id>", voir import_upcoming_matches.py).

    IMPORTANT (26/10/2026) : le filtre `m.scheduled_at > NOW()` est une
    protection anti-fuite de données, en plus de `status = 'scheduled'` —
    un match déjà commencé (ou terminé) peut rester au statut 'scheduled'
    pendant jusqu'à ~24h (update_results_cron.sh ne tourne qu'une fois par
    jour), et pendant ce temps ce script tournait quand même toutes les
    heures : il pouvait donc écraser market_odds_favorite avec une cote
    EN DIRECT (qui reflète déjà le déroulement du match, voire son issue),
    ce qui rendrait la cote artificiellement quasi parfaite pour prédire
    un résultat... qu'elle a en partie observé. Avec ce filtre, dès que
    l'heure prévue du match est passée, on arrête purement et simplement
    de toucher à sa ligne : la dernière valeur stockée reste celle capturée
    strictement AVANT le coup d'envoi, quoi qu'il arrive ensuite côté
    statut. Voir ml-service/analyze_market_odds_experiment.py : relancer
    l'analyse seulement sur des données collectées APRÈS ce correctif."""
    with conn.cursor(pymysql.cursors.DictCursor) as cur:
        cur.execute(
            "SELECT p.id AS prediction_id, p.favorite_player_id, p.probability_favorite, "
            "m.id AS match_id, m.external_ref, m.player_a_id, m.player_b_id "
            "FROM tennis_match m "
            "JOIN prediction p ON p.match_id = m.id "
            "WHERE m.status = 'scheduled' "
            "AND m.scheduled_at > NOW()"
        )
        return cur.fetchall()


def lt_match_id_from_external_ref(external_ref):
    """external_ref vaut "livetennisapi:<id>" pour tout match créé par
    import_upcoming_matches.py (voir ce fichier) — None pour tout le reste
    (matchs historiques Tennismylife, préfixe "tml:"/"wta:", qui ne sont de
    toute façon jamais au statut 'scheduled')."""
    if not external_ref or not external_ref.startswith("livetennisapi:"):
        return None
    raw = external_ref.split(":", 1)[1]
    return raw if raw else None


def fetch_market_odds(api_key, lt_match_id):
    """Copie volontaire de import_upcoming_matches.py::fetch_market_odds
    (même convention que la duplication de fetch_h2h dans
    enrich_head_to_head_livetennisapi.py — scripts indépendants). Renvoie
    (market_prob_p1, market_prob_p2), probabilités implicites de victoire
    selon la documentation LiveTennisAPI, p1/p2 dans le même ordre que
    /matches — ou None si pas de marché/pas de tick exploitable/palier Pro
    pas encore actif. Voir l'avertissement sur le format non documenté des
    champs "price" dans import_upcoming_matches.py."""
    if not lt_match_id:
        return None
    url = f"{LIVETENNISAPI_BASE}/markets/{lt_match_id}/prices?limit=10"
    req = urllib.request.Request(url, headers={
        "Authorization": f"Bearer {api_key}",
        "Accept": "application/json",
        "User-Agent": "Mozilla/5.0 (compatible; TennlyIA/1.0)",
    })
    try:
        with urllib.request.urlopen(req, timeout=20) as resp:
            payload = json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError:
        return None
    except (urllib.error.URLError, ValueError):
        return None

    if payload.get("status") != "active":
        # "closed"/"resolved" (ou absent) : le match est déjà terminé côté
        # LiveTennisAPI (constaté le 21/10/2026 sur le match #205064,
        # "closed" alors que notre base le montrait encore "scheduled" —
        # notre tennis_match.status n'avait simplement pas encore été mis à
        # jour par update_match_results.py). Une cote figée à 0/1 sur un
        # marché clos n'a aucun sens pour un pronostic affiché comme à venir,
        # donc on l'ignore complètement plutôt que de la stocker.
        return None

    ticks = payload.get("prices") or []
    if not ticks:
        return None

    sample_path = LOG_DIR / "odds_raw_sample.json"
    if not sample_path.exists():
        LOG_DIR.mkdir(exist_ok=True)
        sample_path.write_text(
            json.dumps(payload, ensure_ascii=False, indent=2), encoding="utf-8")

    return _extract_side_probabilities(ticks)


def _extract_side_probabilities(ticks):
    """CONFIRMÉ le 21/10/2026 sur un vrai match (European Open,
    LiveTennisAPI #206064) : chaque tick de la liste "prices" ne porte
    qu'UN SEUL côté à la fois (clé "side": 1 ou 2, jamais les deux
    ensemble dans le même tick), avec les clés
    "mid"/"bid"/"ask"/"spread"/"price_source"/"timestamp". ticks est déjà
    trié du plus récent au plus ancien (voir fetch_market_odds) : on garde
    le "mid" (point milieu bid/ask, la meilleure estimation de probabilité
    implicite) le plus récent pour chaque côté. side=1 correspond à p1,
    side=2 à p2 — même ordre que /matches (donc p1<->id_a, p2<->id_b)."""
    if not isinstance(ticks, list):
        return None
    p1 = p2 = None
    for tick in ticks:
        if not isinstance(tick, dict):
            continue
        mid = tick.get("mid")
        if not isinstance(mid, (int, float)):
            continue
        side = tick.get("side")
        if side == 1 and p1 is None:
            p1 = float(mid)
        elif side == 2 and p2 is None:
            p2 = float(mid)
        if p1 is not None and p2 is not None:
            break
    if p1 is None or p2 is None:
        return None
    return p1, p2


def update_prediction_odds(conn, prediction_id, market_odds_favorite, value_edge):
    # odds_captured_at (29/10/2026) : horodatage de CETTE capture précise --
    # voir Prediction::$oddsCapturedAt et analyze_market_odds_experiment.py,
    # c'est ce qui permettra enfin de filtrer les cotes capturées proprement
    # (loin avant le coup d'envoi) de celles potentiellement suspectes.
    captured_at = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
    with conn.cursor() as cur:
        cur.execute(
            "UPDATE prediction SET market_odds_favorite=%s, value_edge=%s, odds_captured_at=%s WHERE id=%s",
            (market_odds_favorite, value_edge, captured_at, prediction_id),
        )
    conn.commit()


def main():
    env = load_env_local()
    api_key = env["LIVETENNIS_API_KEY"]
    db_kwargs = parse_database_url(env["DATABASE_URL"])

    conn = pymysql.connect(**db_kwargs, charset="utf8mb4")
    try:
        rows = fetch_scheduled_predictions(conn)
        print(f"{len(rows)} pronostic(s) de match(s) programmé(s) à vérifier.\n")

        updated, skipped, no_ref = 0, 0, 0
        for i, r in enumerate(rows, start=1):
            lt_match_id = lt_match_id_from_external_ref(r["external_ref"])
            if lt_match_id is None:
                no_ref += 1
                continue

            print(f"[{i}/{len(rows)}] match LiveTennisAPI #{lt_match_id}")
            market_odds = fetch_market_odds(api_key, lt_match_id)

            if market_odds is None:
                print("   Pas de marché exploitable pour l'instant (normal si le match est encore loin, "
                      "ou si le palier Pro n'est pas encore actif), ignoré.")
                skipped += 1
            else:
                market_prob_a, market_prob_b = market_odds
                is_a_favorite = r["favorite_player_id"] == r["player_a_id"]
                market_prob_favorite = market_prob_a if is_a_favorite else market_prob_b
                market_odds_favorite = round(market_prob_favorite, 4)
                value_edge = round(float(r["probability_favorite"]) - market_prob_favorite, 4)
                update_prediction_odds(conn, r["prediction_id"], market_odds_favorite, value_edge)
                print(f"   OK : cote marché favori = {market_odds_favorite:.4f}, edge = {value_edge:+.4f}")
                updated += 1

            if i < len(rows):
                time.sleep(DELAY_BETWEEN_CALLS_SECONDS)

        print(f"\n=== Terminé : {updated} mis à jour, {skipped} ignoré(s) (pas de marché), "
              f"{no_ref} sans référence LiveTennisAPI, sur {len(rows)} pronostic(s) ===")
    finally:
        conn.close()


if __name__ == "__main__":
    main()
