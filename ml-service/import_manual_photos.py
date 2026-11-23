#!/usr/bin/env python3
"""
Photos de joueurs fournies à la main (23/11/2026).

Chaque fichier de ml-service/manual_photos/ porte le nom exact du joueur
(« Martin Landaluce.jpg »). Le script le copie dans
backend/public/uploads/players/<id>.jpg, met à jour player.photo_url et
marque le joueur « manual » dans credits.json : import_player_photos_sport.py
ne remplace plus jamais ces photos.

    python3 ml-service/import_manual_photos.py
puis   bash scripts/make_cutouts.sh   (rendu studio)
"""

import json
import shutil
import time
from pathlib import Path

import pymysql

import import_player_photos_sport as sport

SCRIPT_DIR = Path(__file__).resolve().parent
MANUAL_DIR = SCRIPT_DIR / "manual_photos"
EXTS = (".jpg", ".jpeg", ".png", ".webp")


def main():
    credits = {}
    if sport.CREDITS_FILE.exists():
        try:
            credits = json.loads(sport.CREDITS_FILE.read_text(encoding="utf-8"))
        except ValueError:
            credits = {}

    files = sorted(f for f in MANUAL_DIR.iterdir() if f.suffix.lower() in EXTS)
    conn = sport.db_conn()
    try:
        with conn.cursor(pymysql.cursors.DictCursor) as cur:
            cur.execute("SELECT id, full_name FROM player")
            by_name = {sport.norm(p["full_name"]): p for p in cur.fetchall()}

        sport.UPLOADS_DIR.mkdir(parents=True, exist_ok=True)
        ok = 0
        for f in files:
            p = by_name.get(sport.norm(f.stem))
            if not p:
                print(f"— joueur introuvable : {f.stem}")
                continue
            pid, ext = p["id"], f.suffix.lower()
            for other in EXTS + (".gif",):
                if other != ext:
                    (sport.UPLOADS_DIR / f"{pid}{other}").unlink(missing_ok=True)
            shutil.copyfile(f, sport.UPLOADS_DIR / f"{pid}{ext}")
            url = f"/uploads/players/{pid}{ext}?v={int(time.time())}"
            with conn.cursor() as cur:
                cur.execute("UPDATE player SET photo_url = %s WHERE id = %s", (url, pid))
            conn.commit()
            credits[str(pid)] = {"name": p["full_name"], "file": f.name, "manual": True}
            print(f"OK {p['full_name']} -> {url}")
            ok += 1
    finally:
        conn.close()

    sport.CREDITS_FILE.write_text(json.dumps(credits, ensure_ascii=False, indent=1), encoding="utf-8")
    print(f"\n{ok}/{len(files)} photo(s) importée(s).")


if __name__ == "__main__":
    main()
