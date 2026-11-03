<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Renseigne Plan::$whopPlanId pour "classique" (03/11/2026) : dernière
 * étape de la migration Stripe -> Whop qui restait à faire -- sans ça,
 * WhopCheckoutService::createCheckoutSessionUrl() envoyait un plan_id
 * null à l'API Whop, qui rejetait la création de session de paiement
 * (d'où l'erreur "Impossible de démarrer le paiement pour le moment"
 * observée en test réel). ID récupéré via l'API Whop elle-même
 * (GET /api/v1/plans?account_id=biz_BG6w6suZAvIii7), le dashboard ne
 * l'affiche nulle part directement.
 */
final class Version20261103150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Renseigne whop_plan_id='plan_Ya4oAtisi47mU' pour le plan 'classique' (produit Whop Acces Tennly).";
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET whop_plan_id = 'plan_Ya4oAtisi47mU' WHERE code = 'classique'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET whop_plan_id = NULL WHERE code = 'classique'");
    }
}
