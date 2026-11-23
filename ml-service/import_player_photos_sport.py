#!/usr/bin/env python3
"""
Photos de joueurs EN TENUE DE SPORT (20/11/2026, sur demande).

Problème avec import_player_photos_wikipedia.py : il prend la photo
principale de la page Wikipedia du joueur. Résultat :
  - certains joueurs n'ont pas de photo du tout (page sans image) ;
  - d'autres ont une photo « de ville » (gala, cérémonie, costume...).

Ce script cherche à la place, pour chaque joueur, une photo PRISE SUR UN
COURT dans Wikimedia Commons (la photothèque libre de droits de Wikipedia,
licences Creative Commons / domaine public uniquement — jamais une photo
de presse ou d'agence). Chaque fichier candidat reçoit une note :
  + il porte le nom du joueur (obligatoire) ;
  + son titre / ses catégories parlent de tennis, d'un tournoi, d'un
    match, d'un entraînement (obligatoire : au moins un indice « sport ») ;
  + photo récente, verticale, en bonne définition ;
  - exclu : gala, cérémonie, remise de prix, conférence de presse, tapis
    rouge, visite officielle, photos à plusieurs (« X and Y », double)...
La meilleure note gagne. À défaut, on garde la photo Wikipedia actuelle si
elle n'a rien d'une photo « de ville ». Sinon le joueur garde ce qu'il a
(jamais d'image inventée ; sans photo, le site affiche les initiales).

Corrections à la main : ml-service/player_photo_overrides.json
    {
      "Alex de Minaur": "File:Nom exact du fichier sur Commons.jpg",
      "Un Joueur": null          <- null = ne jamais toucher à ce joueur
    }

Crédits : les licences Creative Commons demandent de citer l'auteur. Le
script écrit backend/public/uploads/players/credits.json (auteur, licence,
lien vers la page du fichier) pour chaque photo choisie ici — à afficher
sur une page « Crédits photos » du site.

Vérification visuelle : backend/public/uploads/players/review.html liste
toutes les photos choisies (visible sur https://tennly.fr/uploads/players/review.html).

Utilisation (sur le VPS, depuis ~/tennly) :
    docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app \
        python3 ml-service/import_player_photos_sport.py            # tous
    ... import_player_photos_sport.py --dry-run                      # ne rien écrire
    ... import_player_photos_sport.py --only-missing                 # joueurs sans photo
    ... import_player_photos_sport.py --player "Alex de Minaur"      # un seul joueur
Puis refaire les détourages de l'écran versus : scripts/make_cutouts.sh
(scripts/import_photos_cron.sh fait les deux chaque jour ; une photo déjà
choisie n'est pas retéléchargée tant que le meilleur fichier ne change pas.)

N'écrit QUE player.photo_url et les fichiers de backend/public/uploads/players/.
"""

import argparse
import html
import json
import os
import re
import sys
import time
import unicodedata
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

try:
    import pymysql
except ImportError:
    sys.exit("Le module 'pymysql' n'est pas installé : pip install pymysql")

SCRIPT_DIR = Path(__file__).resolve().parent
sys.path.insert(0, str(SCRIPT_DIR))
# Réutilise la recherche Wikipedia et le téléchargement local existants.
import import_player_photos_wikipedia as wiki  # noqa: E402

UPLOADS_DIR = wiki.UPLOADS_DIR
OVERRIDES_FILE = SCRIPT_DIR / "player_photo_overrides.json"
CREDITS_FILE = UPLOADS_DIR / "credits.json"
REVIEW_FILE = UPLOADS_DIR / "review.html"

COMMONS_API = "https://commons.wikimedia.org/w/api.php"
USER_AGENT = "TennlyIA/1.0 (+https://tennly.fr; photos libres de droits Wikimedia Commons)"
DELAY = 0.8
HD_WIDTH = 960
MAX_BYTES = 5 * 1024 * 1024


# ---------------------------------------------------------------- outils
def norm(s):
    s = unicodedata.normalize("NFD", s or "")
    s = "".join(c for c in s if unicodedata.category(c) != "Mn")
    s = s.lower().replace("_", " ")
    return re.sub(r"\s+", " ", s)


def strip_tags(s):
    return re.sub(r"<[^>]+>", " ", s or "")


def http_json(url):
    req = urllib.request.Request(url, headers={"User-Agent": USER_AGENT, "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=25) as r:
        return json.loads(r.read().decode("utf-8"))


def has_word(text, word):
    return re.search(rf"(^|[^a-z0-9]){re.escape(word)}([^a-z0-9]|$)", text) is not None


# ------------------------------------------------------- indices de note
SPORT_TERMS = [
    "tennis", "open", "wimbledon", "roland garros", "french open", "us open", "australian open",
    "masters", "atp", "wta", "davis cup", "billie jean king cup", "fed cup", "laver cup",
    "united cup", "hopman cup", "olympic", "olympics", "championships", "finals", "final",
    "semifinal", "quarterfinal", "qualifying", "qualification", "match", "practice", "training",
    "serve", "serving", "forehand", "backhand", "volley", "smash", "in action", "court",
    "indian wells", "miami", "monte carlo", "monte-carlo", "madrid", "rome", "internazionali",
    "cincinnati", "canada", "toronto", "montreal", "shanghai", "paris masters", "rolex paris",
    "bercy", "queen", "halle", "stuttgart", "rotterdam", "dubai", "doha", "acapulco",
    "barcelona", "hamburg", "washington", "citi open", "tokyo", "beijing", "vienna", "basel",
    "eastbourne", "s-hertogenbosch", "rosmalen", "kitzbuhel", "gstaad", "umag", "bastad",
    "wuhan", "guadalajara", "charleston", "brisbane", "adelaide", "auckland", "lyon",
    "geneva", "estoril", "munich", "marseille", "montpellier", "metz", "antwerp", "stockholm",
    "challenger", "itf", "next gen", "r1", "r2", "r3", "r16", "qf", "sf",
    "wmq", "rgq", "mcm", "aoq", "usq",
]
NEG_TERMS = [
    "gala", "award", "awards", "laureus", "premiere", "red carpet", "festival", "ceremony",
    "party", "fashion", "wedding", "signing", "autograph", "press conference", "interview",
    "visit", "visits", "meeting", "minister", "president", "embassy", "ambassador", "dinner",
    "concert", "film", "cinema", "museum", "parade", "reception", "palace", "parliament",
    "met gala", "portrait session", "mural", "statue", "wax", "drawing", "painting",
    "caricature", "stamp", "signature", "logo", "doubles", "mixed", "team photo", "selfie",
    "fans", "crowd", "family", "child", "kid", "baby", "girlfriend", "boyfriend", "wife",
    "husband", "football", "soccer", "basketball", "golf", "podcast",
]
# Au moins UN de ces indices doit être présent : « match », « final »,
# « championships »... existent aussi en natation, en basket, etc.
STRONG_TERMS = [
    "tennis", "tenis", "tennisspieler", "wimbledon", "roland garros", "french open", "us open",
    "australian open", "atp", "wta", "itf", "davis cup", "billie jean king cup", "bjk cup",
    "fed cup", "laver cup", "united cup", "hopman cup", "challenger", "swiss indoors",
    "dc open", "citi open", "miami open", "indian wells", "monte carlo masters", "rolex",
    "internazionali", "queen's club", "wmq", "rgq", "mcm", "aoq", "usq",
]
MIN_SCORE = 5.0

# Noms de TOUS les joueurs de la base (rempli dans main) : une photo dont le
# titre nomme un AUTRE joueur est refusée (ex. « Taylor Fritz - Delray Beach »
# proposée pour Tommy Paul).
OTHER_PLAYERS = []  # [(nom complet normalisé, nom de famille normalisé)]
LAST_NAME_COUNT = {}


def name_variants(name):
    """« Rivera Antonia Vergara » / « Antonia Vergara Rivera » : l'ordre des
    noms varie selon les sources, on essaie les rotations."""
    parts = [p for p in norm(name).replace(".", " ").split() if p]
    out = [" ".join(parts)]
    if len(parts) >= 2:
        out.append(" ".join(parts[1:] + parts[:1]))
        out.append(" ".join(parts[-1:] + parts[:-1]))
    return list(dict.fromkeys(out))


# « X and Y », « X & Y », « X with Y », « X vs Y » dans le TITRE = plusieurs personnes.
MULTI_RE = re.compile(r"\s(and|&|with|und|et|y|vs\.?|versus|v\.?|against|def\.?|contre|gegen)\s")


def year_of(text):
    years = [int(y) for y in re.findall(r"(?<!\d)(20[0-3]\d)(?!\d)", text)]
    return max(years) if years else None


def score_file(page, name):
    """Note d'un fichier Commons pour ce joueur, ou None s'il est exclu."""
    info = (page.get("imageinfo") or [{}])[0]
    title = page.get("title", "")
    mime = info.get("mime", "")
    if mime not in ("image/jpeg", "image/png", "image/webp"):
        return None
    w, h = info.get("width") or 0, info.get("height") or 0
    if w < 500 or h < 500:
        return None

    meta = info.get("extmetadata") or {}
    lic = norm((meta.get("LicenseShortName") or {}).get("value", ""))
    if lic and not any(k in lic for k in ("cc", "public domain", "pd", "attribution", "gfdl", "free art")):
        return None

    t_title = norm(title.removeprefix("File:").rsplit(".", 1)[0])
    catlist = [norm(c.get("title", "").removeprefix("Category:")) for c in page.get("categories") or []]
    cats = " | ".join(catlist)
    desc = norm(strip_tags((meta.get("ImageDescription") or {}).get("value", "")))
    text = f"{t_title} | {cats} | {desc}"
    # Indices « sport » : on ignore les catégories génériques sur la personne
    # (« Tennis players from Australia »...), présentes même sur une photo de gala.
    generic = ("players", "people", "births", "sportspeople", "olympians", "competitors", "male ", "female ")
    sport_text = " | ".join([t_title, desc] + [c for c in catlist if not any(g in c for g in generic)])

    variants = name_variants(name)
    full = variants[0]
    parts = full.split()
    if len(parts) < 2 or any(len(p) < 2 for p in parts[:1]):
        return None  # « A. Panova », « C. Abua » : trop ambigu
    last = parts[-1]
    title_words = set(re.findall(r"[a-z0-9]+", t_title))

    # 1) Aucun AUTRE joueur de la base nommé dans le titre.
    for o_full, o_last in OTHER_PLAYERS:
        if o_full in variants:
            continue
        if o_full in t_title:
            return None
        if o_last not in parts and len(o_last) >= 4 and has_word(t_title, o_last):
            return None

    # 2) Le joueur doit être clairement identifié.
    in_title_full = any(v in t_title for v in variants) or all(p in title_words for p in parts)
    cat_exact = any(c in variants for c in catlist)
    shared_last = LAST_NAME_COUNT.get(last, 0) > 1
    bonus = 0.0
    if in_title_full:
        bonus = 3.0
    elif has_word(t_title, last) and not shared_last and (cat_exact or full in desc):
        bonus = 1.0
    elif cat_exact:
        bonus = -3.0  # titre générique (« Court 17 (4002...) ») : moins sûr
    else:
        return None

    if any(has_word(t_title, n) or has_word(desc[:300], n) or has_word(cats, n) for n in NEG_TERMS):
        return None
    # Photo à plusieurs : l'autre nom apparaît dans le titre à côté du joueur.
    if MULTI_RE.search(f" {t_title} "):
        return None

    # « WMQ23 », « RGQ22 », « MCM23 », « AO26 » : codes de tournoi collés à l'année.
    sport_text = re.sub(r"(wmq|rgq|mcm|aoq|usq)(\d{2})", r"\1 \2", sport_text)
    hits = [s for s in SPORT_TERMS if has_word(sport_text, s)]
    if not hits or not any(has_word(sport_text, s) for s in STRONG_TERMS):
        return None

    score = min(len(hits), 5) * 2.0
    if has_word(t_title, "tennis") or any(has_word(t_title, s) for s in SPORT_TERMS):
        score += 2
    yr = year_of(f"{t_title} {(meta.get('DateTimeOriginal') or {}).get('value', '')}")
    if yr:
        score += max(0, min(yr - 2015, 11)) * 0.6
    ratio = h / w
    if ratio >= 1.0:
        score += 3  # verticale : idéale pour les cartes portrait
    elif w / h > 1.7:
        score -= 3  # très large : joueur souvent minuscule
    if w >= 1200:
        score += 1
    if "featured" in cats or "quality images" in cats or "valued images" in cats:
        score += 2
    score += bonus
    return score if score >= MIN_SCORE else None


# ----------------------------------------------------------- Commons API
def commons_search(name):
    pages = {}
    queries = [f'"{v}"' for v in name_variants(name)[:2]] + [f'"{norm(name)}" tennis']
    for q in queries:
        for pg in _commons_search(q):
            pages[pg.get("pageid", pg.get("title"))] = pg
        if len(pages) >= 40:
            break
        time.sleep(0.3)
    return list(pages.values())


def _commons_search(query):
    params = {
        "action": "query", "format": "json",
        "generator": "search", "gsrnamespace": "6", "gsrlimit": "40",
        "gsrsearch": query,
        "prop": "imageinfo|categories",
        "iiprop": "url|size|mime|extmetadata",
        "iiurlwidth": str(HD_WIDTH),
        "iiextmetadatafilter": "LicenseShortName|Artist|DateTimeOriginal|ImageDescription",
        "cllimit": "max", "clshow": "!hidden",
    }
    data = http_json(f"{COMMONS_API}?{urllib.parse.urlencode(params)}")
    return list(((data.get("query") or {}).get("pages") or {}).values())


def commons_file(title):
    params = {
        "action": "query", "format": "json", "titles": title,
        "prop": "imageinfo|categories",
        "iiprop": "url|size|mime|extmetadata",
        "iiurlwidth": str(HD_WIDTH),
        "iiextmetadatafilter": "LicenseShortName|Artist|DateTimeOriginal|ImageDescription",
        "cllimit": "max", "clshow": "!hidden",
    }
    data = http_json(f"{COMMONS_API}?{urllib.parse.urlencode(params)}")
    pages = list(((data.get("query") or {}).get("pages") or {}).values())
    return pages[0] if pages and "missing" not in pages[0] else None


def credit_of(page):
    info = (page.get("imageinfo") or [{}])[0]
    meta = info.get("extmetadata") or {}
    return {
        "file": page.get("title"),
        "author": re.sub(r"\s+", " ", strip_tags((meta.get("Artist") or {}).get("value", ""))).strip(),
        "license": (meta.get("LicenseShortName") or {}).get("value", ""),
        "source": info.get("descriptionurl") or f"https://commons.wikimedia.org/wiki/{urllib.parse.quote(page.get('title', ''))}",
    }


def save_photo(url, player_id):
    path = urllib.parse.urlsplit(url).path.lower()
    ext = next((e for e in (".jpg", ".jpeg", ".png", ".webp") if path.endswith(e)), ".jpg")
    req = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            data = r.read(MAX_BYTES + 1)
    except (urllib.error.HTTPError, urllib.error.URLError):
        return None
    if not data or len(data) > MAX_BYTES:
        return None
    UPLOADS_DIR.mkdir(parents=True, exist_ok=True)
    for other in (".jpg", ".jpeg", ".png", ".webp", ".gif"):
        if other != ext:
            (UPLOADS_DIR / f"{player_id}{other}").unlink(missing_ok=True)
    (UPLOADS_DIR / f"{player_id}{ext}").write_bytes(data)
    # ?v= : force les navigateurs à recharger la nouvelle photo (même nom de fichier).
    return f"/uploads/players/{player_id}{ext}?v={int(time.time())}"


def infobox_is_ok(name):
    """La photo Wikipedia actuelle est-elle acceptable (pas « de ville ») ?"""
    try:
        title = wiki.find_wikipedia_title(name)
        if not title:
            return False
        summary = wiki.fetch_summary(title)
        src = (summary.get("originalimage") or summary.get("thumbnail") or {}).get("source", "")
        fname = norm(urllib.parse.unquote(src.rsplit("/", 1)[-1]))
        return bool(src) and not any(has_word(fname, n) for n in NEG_TERMS)
    except Exception:
        return False


# --------------------------------------------------------------- base
def db_conn():
    url = os.environ.get("DATABASE_URL")
    if not url:
        url = wiki.load_env_local()["DATABASE_URL"]
    return pymysql.connect(**wiki.parse_database_url(url), charset="utf8mb4")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--dry-run", action="store_true", help="n'écrit rien, affiche seulement les choix")
    ap.add_argument("--only-missing", action="store_true", help="seulement les joueurs sans photo")
    ap.add_argument("--player", help="un seul joueur (nom exact)")
    args = ap.parse_args()

    overrides = {}
    if OVERRIDES_FILE.exists():
        overrides = json.loads(OVERRIDES_FILE.read_text(encoding="utf-8"))
    credits = {}
    if CREDITS_FILE.exists():
        try:
            credits = json.loads(CREDITS_FILE.read_text(encoding="utf-8"))
        except ValueError:
            credits = {}

    conn = db_conn()
    try:
        with conn.cursor(pymysql.cursors.DictCursor) as cur:
            cur.execute("SELECT id, full_name, photo_url FROM player ORDER BY id")
            players = cur.fetchall()
        for pl in players:
            v = name_variants(pl["full_name"])[0]
            if len(v.split()) >= 2:
                lst = v.split()[-1]
                OTHER_PLAYERS.append((v, lst))
                LAST_NAME_COUNT[lst] = LAST_NAME_COUNT.get(lst, 0) + 1
        if args.player:
            players = [p for p in players if norm(p["full_name"]) == norm(args.player)]
        if args.only_missing:
            players = [p for p in players if not p["photo_url"]]
        print(f"{len(players)} joueur(s) à traiter{' (essai à blanc)' if args.dry_run else ''}.\n")

        stats = {"sport": 0, "garde": 0, "rien": 0, "erreur": 0}
        review = []
        for i, p in enumerate(players, 1):
            name, pid = p["full_name"], p["id"]
            print(f"[{i}/{len(players)}] {name} ", end="", flush=True)
            try:
                if (credits.get(str(pid)) or {}).get("manual"):
                    print("— photo fournie à la main, gardée (import_manual_photos.py)")
                    stats["garde"] += 1
                    continue
                if name in overrides and overrides[name] is None:
                    print("— ignoré (override null)")
                    stats["garde"] += 1
                    continue
                best, best_score = None, None
                if overrides.get(name):
                    best = commons_file(overrides[name])
                    best_score = "manuel"
                    if not best:
                        print(f"— override introuvable sur Commons : {overrides[name]}")
                else:
                    for page in commons_search(name):
                        sc = score_file(page, name)
                        if sc is not None and (best_score is None or sc > best_score):
                            best, best_score = page, sc

                if best and p["photo_url"] and (credits.get(str(pid)) or {}).get("file") == best["title"]:
                    print(f"= déjà à jour : {best['title']}")
                    stats["sport"] += 1
                    review.append((name, p["photo_url"], best["title"], "sport"))
                    time.sleep(DELAY)
                    continue
                if best:
                    info = best["imageinfo"][0]
                    url = info.get("thumburl") or info.get("url")
                    if args.dry_run:
                        local = url
                    else:
                        local = save_photo(url, pid) or save_photo(info.get("url"), pid)
                    if local:
                        if not args.dry_run:
                            with conn.cursor() as cur:
                                cur.execute("UPDATE player SET photo_url = %s WHERE id = %s", (local, pid))
                            conn.commit()
                            credits[str(pid)] = {"name": name, **credit_of(best)}
                        print(f"OK sport ({best_score}) : {best['title']}")
                        stats["sport"] += 1
                        review.append((name, local if args.dry_run else local, best["title"], "sport"))
                        continue

                # Pas de photo de match trouvée.
                if p["photo_url"]:
                    flag = "ok" if infobox_is_ok(name) else "À VÉRIFIER"
                    print(f"— pas de photo de match, photo actuelle gardée ({flag})")
                    stats["garde"] += 1
                    review.append((name, p["photo_url"], "photo actuelle", flag))
                else:
                    # Dernier recours pour un joueur SANS photo : la photo de sa
                    # page Wikipedia, si elle n'a rien d'une photo « de ville ».
                    local = None
                    if not args.dry_run and infobox_is_ok(name):
                        local, _ = wiki.fetch_player_photo(name, pid)
                    if local:
                        local = f"{local}?v={int(time.time())}"
                        with conn.cursor() as cur:
                            cur.execute("UPDATE player SET photo_url = %s WHERE id = %s", (local, pid))
                        conn.commit()
                        print(f"OK page Wikipedia : {local}")
                        stats["garde"] += 1
                        review.append((name, local, "page Wikipedia", "ok"))
                    else:
                        print("— aucune photo libre trouvée (initiales sur le site)")
                        stats["rien"] += 1
                        review.append((name, None, "", "aucune"))
            except Exception as e:  # un joueur en erreur n'arrête jamais le lot
                print(f"ERREUR ({e})")
                stats["erreur"] += 1
            time.sleep(DELAY)

        if not args.dry_run:
            CREDITS_FILE.write_text(json.dumps(credits, ensure_ascii=False, indent=1), encoding="utf-8")
        write_review(review)
        print(
            f"\n=== Terminé : {stats['sport']} photo(s) de match, {stats['garde']} photo(s) gardée(s), "
            f"{stats['rien']} sans photo, {stats['erreur']} erreur(s) ==="
        )
        print(f"Vérification : https://tennly.fr/uploads/players/review.html")
    finally:
        conn.close()


def write_review(rows):
    cards = []
    for name, src, file, kind in rows:
        color = {"sport": "#b6ff27", "ok": "#8290a8", "À VÉRIFIER": "#ff6b6b", "aucune": "#ff6b6b"}.get(kind, "#8290a8")
        img = f'<img src="{html.escape(src)}" loading="lazy">' if src else '<div class="no">?</div>'
        cards.append(
            f'<figure>{img}<figcaption><b>{html.escape(name)}</b>'
            f'<span style="color:{color}">{html.escape(kind)}</span>'
            f'<small>{html.escape(file)}</small></figcaption></figure>'
        )
    REVIEW_FILE.parent.mkdir(parents=True, exist_ok=True)
    REVIEW_FILE.write_text(
        "<!doctype html><meta charset=utf-8><meta name=viewport content='width=device-width'>"
        "<meta name=robots content=noindex><title>Photos joueurs</title><style>"
        "body{margin:0;padding:12px;background:#07152d;color:#fff;font:14px Montserrat,system-ui}"
        "main{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}"
        "figure{margin:0;background:#0e2247;border-radius:14px;overflow:hidden}"
        "img,.no{width:100%;aspect-ratio:3/4;object-fit:cover;object-position:50% 20%;display:grid;place-items:center;font-size:40px;color:#8290a8}"
        "figcaption{padding:8px;display:grid;gap:2px}small{color:#8290a8;font-size:10px;word-break:break-all}"
        "</style><main>" + "".join(cards) + "</main>",
        encoding="utf-8",
    )


if __name__ == "__main__":
    main()
