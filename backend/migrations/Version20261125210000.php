<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nettoyage avant le lancement Whop (25/11/2026) :
 *  - désactive les anciennes formules premium et premium-annuel (sans plan
 *    Whop) : seules starter, pro et pro-annuel restent proposées ;
 *  - supprime les abonnements de test sur les anciennes formules classique
 *    et premium (comptes de test, jamais payés via Whop).
 * L'abonnement Pro (accès offert) n'est pas touché.
 * Sauvegarde avant migration : backups/tennly_manuel_avant_whop.sql.gz.
 */
final class Version20261125210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Désactive premium / premium-annuel et supprime les abonnements de test classique / premium.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE s FROM subscription s
            JOIN plan p ON p.id = s.plan_id
            WHERE p.code IN ('classique', 'premium', 'premium-annuel')
              AND s.whop_membership_id IS NULL
            SQL);
        $this->addSql("UPDATE plan SET active = 0 WHERE code IN ('premium', 'premium-annuel')");
    }

    public function down(Schema $schema): void
    {
        // Les abonnements de test supprimés ne sont pas recréés (voir la sauvegarde).
        $this->addSql("UPDATE plan SET active = 1 WHERE code IN ('premium', 'premium-annuel')");
    }
}
