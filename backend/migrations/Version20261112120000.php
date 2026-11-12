<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Page « Joueurs et compétitions » (12/11/2026) : crée
 * tournament_calendar_event — voir TournamentCalendarEvent,
 * App\Command\ImportTournamentCalendarCommand (import automatique depuis le
 * calendrier ATP de Wikipédia, jamais de date inventée) et
 * scripts/import_calendar_cron.sh.
 */
final class Version20261112120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée tournament_calendar_event (calendrier des grandes compétitions).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE tournament_calendar_event (
                id INT AUTO_INCREMENT NOT NULL,
                slug VARCHAR(60) NOT NULL,
                season_year SMALLINT NOT NULL,
                name VARCHAR(120) NOT NULL,
                place VARCHAR(120) NOT NULL,
                surface VARCHAR(20) NOT NULL,
                category VARCHAR(30) NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                fetched_at DATETIME NOT NULL,
                INDEX idx_tournament_calendar_end_date (end_date),
                UNIQUE INDEX uniq_tournament_calendar_slug_year (slug, season_year),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE tournament_calendar_event');
    }
}
