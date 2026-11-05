<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Avis clients (04/11/2026, demande explicite) : crée review — voir
 * Review, SubmitReviewController, ApproveReviewController,
 * RejectReviewController, DeleteReviewController, PublishedReviewExtension.
 * Remplace le placeholder honnête "les vrais avis arriveront ici bientôt"
 * affiché jusqu'ici sur la page d'accueil, PAS par de faux témoignages
 * inventés mais par un vrai formulaire public + une file de modération
 * manuelle côté back-office avant toute publication.
 */
final class Version20261104230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée review (avis clients déposés publiquement, modérés manuellement avant publication).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE review (
                id INT AUTO_INCREMENT NOT NULL,
                author_name VARCHAR(80) NOT NULL,
                rating INT NOT NULL,
                comment TEXT NOT NULL,
                status VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL,
                moderated_at DATETIME DEFAULT NULL,
                INDEX idx_review_status_created (status, created_at),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE review');
    }
}
