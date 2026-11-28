<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Suivi d'activité des comptes connectés (28/11/2026) : une ligne par
 * compte et par jour, avec le nombre de pages vues et la dernière visite.
 * Sert au suivi des comptes créateurs (accès offert) dans la page
 * Statistiques de l'admin. Écrit par App\Service\AnalyticsRecorder.
 */
final class Version20261128170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table user_activity (pages vues par compte et par jour).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE user_activity (
                user_id CHAR(36) NOT NULL,
                day DATE NOT NULL,
                page_views INT NOT NULL DEFAULT 0,
                last_seen_at DATETIME NOT NULL,
                INDEX idx_user_activity_day (day),
                PRIMARY KEY(user_id, day)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE user_activity');
    }
}
