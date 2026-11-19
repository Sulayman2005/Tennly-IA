<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Renommage d'affichage (19/11/2026, décision produit) : "Ultra VIP" devient
 * "VIP Premium". Seul le nom affiché change : le code technique 'ultra-vip'
 * (utilisé par le frontend et CheckoutSessionController) reste identique.
 */
final class Version20261119170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Renomme la formule "Ultra VIP" en "VIP Premium" (nom affiché uniquement, code ultra-vip inchangé).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET name = 'VIP Premium' WHERE code = 'ultra-vip'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET name = 'Ultra VIP' WHERE code = 'ultra-vip'");
    }
}
