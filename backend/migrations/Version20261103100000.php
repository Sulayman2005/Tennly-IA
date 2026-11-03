<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajuste le prix de la formule "Classique" à 7,99 €/mois (03/11/2026,
 * décision produit) pour correspondre exactement au produit créé côté
 * Whop (dashboard Tennly) -- Plan::$priceCents n'est qu'un AFFICHAGE côté
 * Tennly (WhopCheckoutService::createCheckoutSessionUrl() n'envoie jamais
 * le prix à Whop, seulement le plan_id), donc il doit rester manuellement
 * synchronisé avec le montant réellement configuré sur Whop pour éviter
 * qu'un visiteur voie un prix sur Tennly et soit facturé un autre montant
 * sur Whop.
 */
final class Version20261103100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Passe le prix de la formule Classique de 9,99 EUR a 7,99 EUR (price_cents 999 -> 799), pour correspondre au produit Whop.";
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET price_cents = 799 WHERE code = 'classique'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET price_cents = 999 WHERE code = 'classique'");
    }
}
