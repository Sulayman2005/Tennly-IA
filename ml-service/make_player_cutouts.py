#!/usr/bin/env python3
"""
Détourage des photos de joueurs pour l'écran "versus" (18/11/2026).

Pour chaque photo déjà téléchargée par import_player_photos_wikipedia.py
(backend/public/uploads/players/<id>.<ext>), on enlève le fond (rembg,
modèle "u2net_human_seg" spécialisé personnes) et on enregistre le joueur
seul, sur fond transparent, dans :

    backend/public/uploads/players/cutout/<id>.webp

L'image est recadrée sur la silhouette (tête en haut), pour que les deux
joueurs du versus soient toujours alignés de la même façon. Le frontend
charge ce fichier en priorité et retombe sur la photo normale s'il
n'existe pas (voir cutoutUrl dans MatchDetailView.vue).

Ne touche jamais la base de données ni les photos d'origine. Un détourage
raté (silhouette presque vide) n'est pas enregistré : le site garde alors la
photo normale. Ne refait que les photos nouvelles ou modifiées depuis le
dernier passage (FORCE=1 pour tout refaire).

Lancé par scripts/make_cutouts.sh (conteneur Python dédié, pour ne pas
alourdir l'image de prod avec rembg/onnxruntime).
"""

import os
import sys
from pathlib import Path

import numpy as np
from PIL import Image
from rembg import new_session, remove
from scipy import ndimage

SCRIPT_DIR = Path(__file__).resolve().parent
UPLOADS_DIR = SCRIPT_DIR.parent / "backend" / "public" / "uploads" / "players"
CUTOUT_DIR = UPLOADS_DIR / "cutout"
EXTS = (".jpg", ".jpeg", ".png", ".webp", ".gif")
MAX_HEIGHT = 1400
MIN_SUBJECT_RATIO = 0.06  # silhouette < 6 % de l'image => détourage raté
FORCE = os.environ.get("FORCE") == "1"


def cutout(session, src: Path, dst: Path) -> str:
    img = Image.open(src).convert("RGB")
    out = remove(img, session=session, post_process_mask=True)
    # Alpha resserré : le voile presque transparent laissé autour du joueur
    # (qui dessinait un léger rectangle sur le fond bleu) disparaît, les
    # bords restent doux.
    alpha = out.getchannel("A").point(lambda v: 0 if v < 70 else min(255, round((v - 70) * 255 / 150)))
    # Ne garde que le joueur : les morceaux de décor détachés de la
    # silhouette (taches, bouts de bâche) sont supprimés.
    a = np.asarray(alpha)
    labels, n = ndimage.label(a > 0)
    if n > 1:
        sizes = ndimage.sum(np.ones_like(a), labels, index=range(1, n + 1))
        keep = [i + 1 for i, sz in enumerate(sizes) if sz >= 0.08 * sizes.max()]
        a = np.where(np.isin(labels, keep), a, 0).astype(np.uint8)
        alpha = Image.fromarray(a, "L")
    out.putalpha(alpha)
    bbox = alpha.point(lambda v: 255 if v > 24 else 0).getbbox()
    if not bbox:
        return "vide"
    filled = sum(alpha.histogram()[129:]) / (alpha.width * alpha.height)
    if filled < MIN_SUBJECT_RATIO:
        return f"silhouette trop petite ({filled:.0%})"
    # recadrage sur la silhouette, petite marge sur les côtés et en haut
    l, t, r, b = bbox
    pad_x = int((r - l) * 0.06)
    pad_t = int((b - t) * 0.04)
    out = out.crop((max(0, l - pad_x), max(0, t - pad_t), min(out.width, r + pad_x), b))
    if out.height > MAX_HEIGHT:
        out = out.resize((round(out.width * MAX_HEIGHT / out.height), MAX_HEIGHT), Image.LANCZOS)
    dst.parent.mkdir(parents=True, exist_ok=True)
    tmp = dst.with_suffix(".tmp.webp")
    out.save(tmp, "WEBP", quality=90, method=6)
    tmp.replace(dst)
    return "ok"


def main():
    photos = sorted(p for p in UPLOADS_DIR.iterdir() if p.is_file() and p.suffix.lower() in EXTS)
    todo = []
    for p in photos:
        dst = CUTOUT_DIR / f"{p.stem}.webp"
        if FORCE or not dst.exists() or dst.stat().st_mtime < p.stat().st_mtime:
            todo.append((p, dst))
    print(f"{len(photos)} photo(s), {len(todo)} à détourer.")
    if not todo:
        return
    session = new_session("u2net_human_seg")
    ok = 0
    for i, (src, dst) in enumerate(todo, 1):
        try:
            res = cutout(session, src, dst)
        except Exception as e:  # une photo illisible ne bloque pas le lot
            res = f"erreur ({e})"
        if res == "ok":
            ok += 1
        print(f"[{i}/{len(todo)}] {src.name} : {res}")
    print(f"\n=== Terminé : {ok} détourage(s) sur {len(todo)} ===")


if __name__ == "__main__":
    sys.exit(main())
