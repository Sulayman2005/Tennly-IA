#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Charge le modèle XGBoost entraîné par train_model.py (ml-service/model/) et
expose predict_probability(feature_dict) pour que les scripts d'import
(import_upcoming_matches.py, et plus tard import_real_data.py) puissent
l'utiliser à la place de la formule Elo brute.

Conçu pour ne JAMAIS faire planter le script appelant :
  - Si xgboost n'est pas installé -> MODEL_AVAILABLE = False.
  - Si le modèle n'a pas encore été entraîné (fichiers absents dans
    ml-service/model/, voir train_model.py) -> MODEL_AVAILABLE = False.
Dans les deux cas, le script appelant doit retomber sur la formule Elo
(hist.elo_win_probability) — voir son usage dans import_upcoming_matches.py.

Les features attendues sont EXACTEMENT celles définies dans
train_model.FEATURE_COLUMNS / train_model.build_feature_row (pas réimporté
depuis train_model.py pour éviter que cette dépendance elle-même dépende de
xgboost au niveau du module — voir sa propre garde d'import). build_feature_row
est donc dupliqué ici à l'identique ; si tu changes les features d'un côté,
change les deux (l'ordre exact des colonnes vit dans
ml-service/model/feature_columns.json, généré par train_model.py, donc les
deux restent forcément synchronisés sur l'ORDRE même si le code diverge).
"""

import json
from pathlib import Path

SCRIPT_DIR = Path(__file__).resolve().parent
MODEL_DIR = SCRIPT_DIR / "model"

MODEL_AVAILABLE = False
MODEL_VERSION = None
_booster = None
_feature_columns = None
_calibration = None  # voir _apply_calibration() plus bas ; None = pas de recalibration (modèle entraîné avant le 30/10/2026, ou fichier absent)

try:
    import xgboost as _xgb

    _model_path = MODEL_DIR / "tennis_model.json"
    _columns_path = MODEL_DIR / "feature_columns.json"
    _metadata_path = MODEL_DIR / "metadata.json"
    _calibration_path = MODEL_DIR / "calibration.json"

    if _model_path.exists() and _columns_path.exists():
        _booster = _xgb.Booster()
        _booster.load_model(str(_model_path))
        _feature_columns = json.loads(_columns_path.read_text(encoding="utf-8"))
        MODEL_VERSION = "xgboost-v1-2026.08"
        if _metadata_path.exists():
            _meta = json.loads(_metadata_path.read_text(encoding="utf-8"))
            MODEL_VERSION = _meta.get("model_version", MODEL_VERSION)
        # Recalibration des probabilités (30/10/2026, voir train_model.py et
        # /fiabilite du site) : facultative et rétrocompatible à dessein —
        # un ancien dossier model/ sans calibration.json continue de
        # fonctionner tel quel (probas brutes, comportement d'avant), jamais
        # une erreur bloquante, même logique que pour xgboost lui-même.
        if _calibration_path.exists():
            _calibration = json.loads(_calibration_path.read_text(encoding="utf-8"))
        MODEL_AVAILABLE = True
except ImportError:
    pass  # xgboost non installé -> reste indisponible, jamais une erreur


def build_feature_row(rank1, rank2, elo1_overall, elo2_overall, elo1_surf, elo2_surf,
                       serve1, serve2, return1, return2, momentum1, momentum2,
                       form1, form2, rest1, rest2, h2h1, h2h2, hand_edge1, hand_edge2,
                       fatigue1, fatigue2, indoor1, indoor2, upset1, upset2, tour_is_wta=0):
    """Identique à train_model.build_feature_row — voir ce fichier pour le
    détail de chaque signal. "player1" est le joueur dont on veut connaître
    P(victoire) ; tous les écarts sont [player1 - player2].

    tour_is_wta : 1 si CE match est un match WTA, 0 si ATP (les deux joueurs
    d'un même match sont forcément du même circuit, donc c'est une info par
    match, pas par joueur — voir train_model.py, modèle combiné ATP+WTA).
    Défaut 0 (ATP) pour rester compatible avec un éventuel appelant qui
    n'aurait pas encore été mis à jour."""

    def diff_known(v1, v2, default=0.0):
        if v1 is None or v2 is None:
            return default, 0
        return v1 - v2, 1

    rank_diff, rank_known = diff_known(
        float(rank2) if rank2 is not None else None,
        float(rank1) if rank1 is not None else None,
    )
    momentum_diff, momentum_known = diff_known(momentum1, momentum2)
    form_diff, form_known = diff_known(form1, form2)
    rest_diff, rest_known = diff_known(rest1, rest2)
    hand_edge_diff, hand_edge_known = diff_known(hand_edge1, hand_edge2)
    fatigue_diff, fatigue_known = diff_known(fatigue2, fatigue1)
    indoor_diff, indoor_known = diff_known(indoor1, indoor2)
    upset_diff, upset_known = diff_known(upset1, upset2)
    h2h_known = 1 if (h2h1 + h2h2) > 0 else 0

    return {
        "rank_diff": rank_diff, "rank_known": rank_known,
        "elo_overall_diff": elo1_overall - elo2_overall,
        "elo_surface_diff": elo1_surf - elo2_surf,
        "serve_diff": serve1 - serve2,
        "return_diff": return1 - return2,
        "momentum_diff": momentum_diff, "momentum_known": momentum_known,
        "form_diff": form_diff, "form_known": form_known,
        "rest_diff": rest_diff, "rest_known": rest_known,
        "h2h_diff": h2h1 - h2h2, "h2h_known": h2h_known,
        "hand_edge_diff": hand_edge_diff, "hand_edge_known": hand_edge_known,
        "fatigue_diff": fatigue_diff, "fatigue_known": fatigue_known,
        "indoor_diff": indoor_diff, "indoor_known": indoor_known,
        "upset_diff": upset_diff, "upset_known": upset_known,
        "tour_is_wta": tour_is_wta,
    }


def _apply_calibration(raw_probability):
    """Recale une probabilité brute du modèle XGBoost via la table de points
    apprise par IsotonicRegression dans train_model.py (calibration.json) —
    interpolation linéaire entre les deux seuils encadrant raw_probability,
    exactement le comportement par défaut de IsotonicRegression.predict()
    entre deux seuils connus (constant au-delà des bornes, comme
    out_of_bounds="clip" côté entraînement). Pas de dépendance scikit-learn
    ici : juste deux listes de nombres et une interpolation à la main (voir
    le commentaire sur _calibration plus haut pour le pourquoi).
    Renvoie raw_probability inchangée si _calibration est None."""
    if _calibration is None:
        return raw_probability

    xs = _calibration["x_thresholds"]
    ys = _calibration["y_thresholds"]
    # clip_min/clip_max : voir CALIBRATION_CLIP_MIN/MAX dans train_model.py
    # -- defauts de secours (0.03/0.97) pour un calibration.json genere
    # avant leur ajout (incident du 29/10/2026 : sans cette borne, une
    # tranche mappee a exactement 0.0/1.0 par IsotonicRegression peut faire
    # exploser le log loss sur un seul pronostic qui se revele faux).
    clip_min = _calibration.get("clip_min", 0.03)
    clip_max = _calibration.get("clip_max", 0.97)

    if raw_probability <= xs[0]:
        calibrated = ys[0]
    elif raw_probability >= xs[-1]:
        calibrated = ys[-1]
    else:
        calibrated = raw_probability  # filet de sécurité, ne devrait jamais être utilisé
        # Recherche linéaire : quelques dizaines de seuils tout au plus, pas
        # besoin de bisect pour un volume aussi petit.
        for i in range(len(xs) - 1):
            if xs[i] <= raw_probability <= xs[i + 1]:
                if xs[i + 1] == xs[i]:
                    calibrated = ys[i]
                else:
                    t = (raw_probability - xs[i]) / (xs[i + 1] - xs[i])
                    calibrated = ys[i] + t * (ys[i + 1] - ys[i])
                break

    return min(max(calibrated, clip_min), clip_max)


def predict_probability(feature_dict):
    """Renvoie P(player1 gagne), entre 0 et 1 — recalibrée si
    calibration.json est présent (voir _apply_calibration ci-dessus),
    probabilité brute du modèle sinon. N'appeler que si MODEL_AVAILABLE est
    True."""
    if not MODEL_AVAILABLE:
        raise RuntimeError(
            "model_inference.predict_probability() appelé alors que MODEL_AVAILABLE "
            "est False — vérifie MODEL_AVAILABLE avant d'appeler cette fonction."
        )
    vector = [[feature_dict[c] for c in _feature_columns]]
    dmatrix = _xgb.DMatrix(vector, feature_names=_feature_columns)
    raw_probability = float(_booster.predict(dmatrix)[0])
    return _apply_calibration(raw_probability)