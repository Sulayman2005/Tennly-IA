<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retour à 3 formules (17/11/2026, décision produit) :
 *  - Classique : 7,99 €/mois (inchangée, déjà reliée à Whop)
 *  - VIP       : 19,99 €/mois (réactivée, passe de trimestrielle à mensuelle)
 *  - Ultra VIP : 49,99 €/mois (nouvelle)
 *
 * whop_plan_id de VIP est remis à NULL volontairement : l'ancien plan Whop de
 * VIP (s'il existait) correspondait à l'ancien prix trimestriel, il ne faut
 * surtout pas facturer ce montant-là. Tant que VIP et Ultra VIP n'ont pas leur
 * vrai plan Whop (à créer dans le dashboard Whop puis à renseigner par une
 * migration comme Version20261103150000), CheckoutSessionController refuse
 * proprement le paiement de ces deux formules ("arrive très bientôt").
 */
final class Version20261117100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Réactive VIP (19,99 EUR/mois) et ajoute Ultra VIP (49,99 EUR/mois), sans plan Whop pour l\'instant.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET name = 'VIP', price_cents = 1999, currency = 'EUR', billing_period = 'month', whop_plan_id = NULL, active = 1 WHERE code = 'vip'");
        $this->addSql("INSERT INTO plan (code, name, price_cents, currency, billing_period, active) SELECT 'vip', 'VIP', 1999, 'EUR', 'month', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM plan WHERE code = 'vip')");
        $this->addSql("INSERT INTO plan (code, name, price_cents, currency, billing_period, active) SELECT 'ultra-vip', 'Ultra VIP', 4999, 'EUR', 'month', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM plan WHERE code = 'ultra-vip')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET active = 0 WHERE code IN ('vip', 'ultra-vip')");
    }
}
