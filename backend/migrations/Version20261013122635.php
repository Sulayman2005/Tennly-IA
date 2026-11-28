<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Perf (13/10/2026) : index manquants sur tennis_match.surface,
 * tennis_match.status et tennis_match.tournament_name. Avant cette
 * migration, seuls player_a_id/player_b_id/scheduled_at avaient un index —
 * les filtres de l'accueil (/api/tennis_matches?surface=...&status[]=...)
 * et la recherche par tournoi forçaient donc un scan complet de la table à
 * chaque appel. InnoDB (le moteur par défaut, utilisé ici) crée les index
 * secondaires en ligne par défaut (ALGORITHM=INPLACE) : pas de
 * verrouillage long de la table pendant la migration.
 */
final class Version20261013122635 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute des index sur tennis_match.surface, .status et .tournament_name (perf).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_tennis_match_surface ON tennis_match (surface)');
        $this->addSql('CREATE INDEX idx_tennis_match_status ON tennis_match (status)');
        $this->addSql('CREATE INDEX idx_tennis_match_tournament_name ON tennis_match (tournament_name)');
        $this->addSql('CREATE INDEX idx_tennis_match_surface_status_scheduled ON tennis_match (surface, status, scheduled_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_tennis_match_surface_status_scheduled ON tennis_match');
        $this->addSql('DROP INDEX idx_tennis_match_tournament_name ON tennis_match');
        $this->addSql('DROP INDEX idx_tennis_match_status ON tennis_match');
        $this->addSql('DROP INDEX idx_tennis_match_surface ON tennis_match');
    }
}
