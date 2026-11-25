<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Agent IA de référencement (25/11/2026) : crée seo_page — voir SeoPage et
 * App\Command\GenerateSeoPagesCommand.
 */
final class Version20261125090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée seo_page (pages de référencement générées par l\'agent IA à partir des données réelles).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE seo_page (
                id INT AUTO_INCREMENT NOT NULL,
                slug VARCHAR(190) NOT NULL,
                subject_key VARCHAR(120) NOT NULL,
                page_type VARCHAR(20) NOT NULL,
                status VARCHAR(20) NOT NULL,
                title VARCHAR(255) NOT NULL,
                meta_description VARCHAR(255) NOT NULL,
                h1 VARCHAR(255) NOT NULL,
                intro LONGTEXT NOT NULL,
                sections JSON NOT NULL,
                faq JSON NOT NULL,
                facts JSON NOT NULL,
                links JSON NOT NULL,
                rejection_reason LONGTEXT DEFAULT NULL,
                model VARCHAR(60) NOT NULL,
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                published_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                approved_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                UNIQUE INDEX UNIQ_SEO_PAGE_SLUG (slug),
                UNIQUE INDEX UNIQ_SEO_PAGE_SUBJECT (subject_key),
                INDEX idx_seo_page_status_published (status, published_at),
                INDEX idx_seo_page_approved (approved_at),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE seo_page');
    }
}
