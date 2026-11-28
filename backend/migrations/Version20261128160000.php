<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Statistiques du tableau de bord admin (28/11/2026, demande du CEO) :
 *  - page_view        : une ligne par page vue sur le site public. Le visiteur
 *                       n'est identifié que par un hachage de son IP et de son
 *                       navigateur, salé chaque jour (impossible de le suivre
 *                       d'un jour à l'autre, aucun cookie) ;
 *  - login_event      : une ligne par connexion (e-mail, Google, Apple) ;
 *  - checkout_attempt : une ligne par paiement Whop démarré, complétée quand
 *                       Whop confirme l'abonnement (sinon = panier abandonné).
 * Ces tables ne sont pas des entités Doctrine : elles sont lues et écrites
 * par App\Service\AnalyticsRecorder et AdminAnalyticsController.
 */
final class Version20261128160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tables page_view, login_event et checkout_attempt (statistiques admin).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE page_view (
                id BIGINT AUTO_INCREMENT NOT NULL,
                day DATE NOT NULL,
                path VARCHAR(255) NOT NULL,
                referrer_host VARCHAR(255) DEFAULT NULL,
                visitor_hash CHAR(64) NOT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_page_view_day (day),
                INDEX idx_page_view_day_visitor (day, visitor_hash),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE login_event (
                id BIGINT AUTO_INCREMENT NOT NULL,
                user_id CHAR(36) NOT NULL,
                method VARCHAR(16) NOT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_login_event_created (created_at),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE checkout_attempt (
                id BIGINT AUTO_INCREMENT NOT NULL,
                user_id CHAR(36) NOT NULL,
                plan_code VARCHAR(50) NOT NULL,
                created_at DATETIME NOT NULL,
                completed_at DATETIME DEFAULT NULL,
                INDEX idx_checkout_attempt_user (user_id),
                INDEX idx_checkout_attempt_created (created_at),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE checkout_attempt');
        $this->addSql('DROP TABLE login_event');
        $this->addSql('DROP TABLE page_view');
    }
}
