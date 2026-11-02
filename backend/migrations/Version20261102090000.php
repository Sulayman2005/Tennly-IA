<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Passage à une formule unique (02/11/2026, décision produit) : Tennly ne
 * propose plus que "Classique" (9,99 €/mois) — "VIP" et "VIP annuel" sont
 * désactivées plutôt que supprimées, pour ne jamais casser une
 * Subscription déjà existante qui les référence (contrainte de clé
 * étrangère Subscription -> Plan) ni perdre l'historique. PlanRepository::
 * findOneByCode() filtre déjà sur active=true, donc elles deviennent
 * immédiatement impossibles à choisir pour un nouvel abonnement (voir
 * CheckoutSessionController) sans toucher aux abonnés déjà sur ces
 * formules, s'il y en a.
 *
 * "classique" n'a pas besoin d'être touchée : déjà à 999 centimes (9,99 €),
 * EUR, mensuelle — exactement la formule unique demandée.
 */
final class Version20261102090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Désactive les formules VIP et VIP annuel -- une seule formule (Classique, 9,99 €/mois) reste active.";
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET active = 0 WHERE code IN ('vip', 'vip-annuel')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET active = 1 WHERE code IN ('vip', 'vip-annuel')");
    }
}
