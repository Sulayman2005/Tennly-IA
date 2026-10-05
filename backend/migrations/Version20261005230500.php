<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute les colonnes nécessaires à la migration Stripe -> Whop, en pur
 * ajout : les anciennes colonnes stripe_customer_id / stripe_subscription_id
 * (subscription) et stripe_price_id (plan) sont volontairement conservées
 * (historique des abonnés existants) — Doctrine les ignore simplement
 * puisque les entités ne les mappent plus.
 */
final class Version20261005230500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute whop_membership_id/cancel_at_period_end (subscription) et whop_plan_id (plan), sans toucher aux colonnes Stripe existantes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscription ADD whop_membership_id VARCHAR(120) DEFAULT NULL, ADD cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql('ALTER TABLE plan ADD whop_plan_id VARCHAR(120) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscription DROP whop_membership_id, DROP cancel_at_period_end');
        $this->addSql('ALTER TABLE plan DROP whop_plan_id');
    }
}
