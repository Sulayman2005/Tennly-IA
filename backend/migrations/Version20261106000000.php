<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Page "Actualités" (06/11/2026, demande explicite) : crée news_article —
 * voir NewsArticle, App\Command\ImportTennisNewsCommand (import automatique
 * depuis de vrais flux RSS, JAMAIS d'article inventé ni recopié en entier),
 * scripts/import_news_cron.sh.
 */
final class Version20261106000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Crée news_article (actualités tennis importées depuis des flux RSS publics).";
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE news_article (
                id INT AUTO_INCREMENT NOT NULL,
                title VARCHAR(500) NOT NULL,
                excerpt LONGTEXT DEFAULT NULL,
                source_name VARCHAR(100) NOT NULL,
                source_url VARCHAR(1000) NOT NULL,
                image_url VARCHAR(1000) DEFAULT NULL,
                published_at DATETIME NOT NULL,
                fetched_at DATETIME NOT NULL,
                INDEX idx_news_article_published_at (published_at),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
        // source_url peut dépasser la limite d'index MySQL par défaut
        // (utf8mb4 = 4 octets/caractère, 1000 caractères = 4000 octets > la
        // limite de clé InnoDB sur une table MyISAM/ancien innodb_large_prefix
        // désactivé) : un index préfixé sur les 255 premiers caractères
        // suffit largement à l'unicité pratique (une URL identique au-delà
        // de 255 caractères diffère quasi toujours avant ce point) sans
        // risquer l'échec de la migration selon la configuration MySQL du
        // serveur.
        $this->addSql('CREATE UNIQUE INDEX uniq_news_article_source_url ON news_article (source_url(255))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE news_article');
    }
}
