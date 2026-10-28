<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Essai gratuit (28/10/2026) : ajoute tennis_match.is_free_sample. Un seul
 * match désigné par un admin (voir SetFreeSampleMatchController) reste
 * accessible en analyse complète pour tout visiteur, abonné ou non — voir
 * TennisMatch::$isFreeSample et la sécurité de Prediction::class.
 */
final class Version20261028120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Ajoute tennis_match.is_free_sample (essai gratuit, même match pour tous les visiteurs).";
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE tennis_match ADD is_free_sample TINYINT(1) NOT NULL DEFAULT 0");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE tennis_match DROP is_free_sample");
    }
}
