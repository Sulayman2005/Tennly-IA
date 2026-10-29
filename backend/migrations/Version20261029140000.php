<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
 * crée free_trial_assignment, qui mémorise quel match a été tiré au sort
 * pour quel visiteur (cookie anonyme) — voir FreeTrialAssignment,
 * GetFreeSampleMatchController, FreeTrialVoter.
 */
final class Version20261029140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Crée free_trial_assignment (un match gratuit tiré au sort par visiteur, essai gratuit).";
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE free_trial_assignment (
                id INT AUTO_INCREMENT NOT NULL,
                match_id INT NOT NULL,
                visitor_token VARCHAR(64) NOT NULL,
                assigned_at DATETIME NOT NULL,
                UNIQUE INDEX uniq_free_trial_visitor_token (visitor_token),
                INDEX idx_free_trial_assignment_match (match_id),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql('ALTER TABLE free_trial_assignment ADD CONSTRAINT fk_free_trial_assignment_match FOREIGN KEY (match_id) REFERENCES tennis_match (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE free_trial_assignment DROP FOREIGN KEY fk_free_trial_assignment_match');
        $this->addSql('DROP TABLE free_trial_assignment');
    }
}
