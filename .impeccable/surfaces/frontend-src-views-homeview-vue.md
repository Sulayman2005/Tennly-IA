---
version: 1
slug: "frontend-src-views-homeview-vue"
primary_target: "frontend/src/views/HomeView.vue"
related_targets: ["frontend/src/views/MatchesView.vue","frontend/src/views/MatchDetailView.vue"]
---

## Scope

Whole public frontend (Vue SPA). Home = Persuade; matches, match detail, players,
tournaments, news, reliability, login, paywall, account = Operate/Read. Admin: tokens + font only.

## Direction contract

THESIS: Tennly is a match sheet, not a startup landing. The number and its reason carry
the page. Refuses: blurred hero photo + single CTA, gradient/glass cards, eyebrow + one
highlighted word headings, icon-tile grids.

OWN-WORLD: warm paper #F4F2EC, navy ink #07152D, hairline 1px rules instead of shadows,
lime #B6FF27 only as a fill under navy text (favourite, live, primary action). Fixed
surface colours: clay #B5532A, grass #3E6B35, hard #2F5A86, indoor slate #5B6577.
Archivo variable only: condensed heavy for names/scores/big figures, normal width for
text, tabular numerals everywhere. Radii 6px controls / 10px panels.

STORY: the visitor sees a real upcoming match with its split probability bar, sees the
model's verified record, opens the board of today's matches.

FIRST VIEWPORT: left, headline (« Les probabilités de chaque match ATP et WTA, calculées
sur l'historique réel. ») and the action « Voir les matchs du jour ». Right/below, the
featured next match as a sheet: tournament, surface tag, two names in condensed caps, one
split bar with 50 % tick, figures at each end. Model accuracy line under it, from the API.

FORM: tennis score sheet / stats page. seed: none (pinned) — owner approved in words:
"Yes, I approve this direction." for the « feuille de match » direction (palette, Archivo,
split bars, hairlines) proposed in session.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
