<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute prediction.odds_captured_at (29/10/2026) : horodatage de la
 * dernière capture de market_odds_favorite/value_edge par
 * enrich_market_odds_livetennisapi.py — permet enfin de distinguer, dans
 * analyze_market_odds_experiment.py, les cotes capturées proprement
 * (avant coup d'envoi) de celles potentiellement polluées par le bug
 * anti-fuite corrigé le 26/10/2026 (voir Prediction::$oddsCapturedAt).
 */
final class Version20261029200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Ajoute prediction.odds_captured_at (horodatage de capture des cotes de marché).";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE prediction ADD odds_captured_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE prediction DROP odds_captured_at');
    }
}
