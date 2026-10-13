-- Index de performance pour tennis_match (13/10/2026)
-- A exécuter directement sur la base de production (PostgreSQL) via psql,
-- PAS via Doctrine Migrations : l'historique de migrations de ce projet est
-- en dialecte MySQL (choix fait pour le développement local XAMPP/WAMP, voir
-- commentaire en tête de backend/migrations/Version20260101000000.php) alors
-- que la prod tourne sur PostgreSQL — ajouter ces index via une migration
-- risquerait de rejouer un historique incompatible. CREATE INDEX
-- CONCURRENTLY ne verrouille pas la table (le site reste utilisable pendant
-- la création), et IF NOT EXISTS rend ce script rejouable sans risque.
--
-- Pourquoi : les filtres de l'accueil (/api/tennis_matches?surface=...&
-- status[]=...) et la recherche par tournoi ne profitaient d'aucun index sur
-- ces colonnes (seuls player_a_id, player_b_id et scheduled_at en avaient
-- un) — chaque filtre forçait un scan complet de la table.
--
-- Usage : psql "$DATABASE_URL" -f scripts/add_perf_indexes.sql
-- (ou copier-coller le contenu dans une session psql interactive)

CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tennis_match_surface
    ON tennis_match (surface);

CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tennis_match_status
    ON tennis_match (status);

CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tennis_match_tournament_name
    ON tennis_match (tournament_name);

-- Index composite pour la requête exacte utilisée par le carrousel d'accueil
-- (filtre surface + status, trié par date) :
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tennis_match_surface_status_scheduled
    ON tennis_match (surface, status, scheduled_at);
