<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Branche les formules Tennly sur leurs plans Whop (25/11/2026), tous en EUR :
 *  - starter    : 10 €/mois → plan_EhgfSW5r1LkNy
 *  - pro        : 19 €/mois → plan_UIFj762QXMjvO
 *  - pro-annuel : 99 €/an   → plan_VT4aTE2u9ebw2
 * Sans ces identifiants, le bouton de paiement ne peut pas créer de checkout
 * et le webhook ne sait pas quelle formule activer.
 */
final class Version20261125200000 extends AbstractMigration
{
    private const PLANS = [
        'starter' => 'plan_EhgfSW5r1LkNy',
        'pro' => 'plan_UIFj762QXMjvO',
        'pro-annuel' => 'plan_VT4aTE2u9ebw2',
    ];

    public function getDescription(): string
    {
        return 'Identifiants des plans Whop (EUR) pour Starter, Pro et Pro Annuel.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::PLANS as $code => $whopPlanId) {
            $this->addSql('UPDATE plan SET whop_plan_id = ? WHERE code = ?', [$whopPlanId, $code]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE plan SET whop_plan_id = NULL WHERE code IN ('starter', 'pro', 'pro-annuel')");
    }
}
