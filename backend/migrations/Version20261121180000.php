<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nouvelles formules (21/11/2026, sur demande) :
 *  - starter    : Starter, 10 €/mois, 1 analyse complète par jour ;
 *  - pro        : Pro, 19 €/mois, analyses illimitées ;
 *  - pro-annuel : Pro Annuel, 99 €/an, analyses illimitées.
 * Les anciennes (classique, vip, vip-annuel, ultra-vip) sont désactivées
 * (plus proposées ; un éventuel abonné existant garde son accès).
 * Les accès gratuits (sans membership Whop, ex. compte créateurs) passent
 * de VIP Premium à Pro.
 * whop_plan_id reste NULL : à renseigner une fois les tarifs créés sur Whop.
 */
final class Version20261121180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Formules Starter / Pro / Pro Annuel + table analysis_unlock (1 analyse par jour pour Starter).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE analysis_unlock (
                id INT AUTO_INCREMENT NOT NULL,
                user_id CHAR(36) NOT NULL,
                match_id INT NOT NULL,
                unlocked_at DATETIME NOT NULL,
                UNIQUE INDEX uniq_analysis_unlock_user_match (user_id, match_id),
                INDEX idx_analysis_unlock_match (match_id),
                PRIMARY KEY(id)
            ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql('ALTER TABLE analysis_unlock ADD CONSTRAINT fk_analysis_unlock_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE analysis_unlock ADD CONSTRAINT fk_analysis_unlock_match FOREIGN KEY (match_id) REFERENCES tennis_match (id) ON DELETE CASCADE');

        foreach ([['starter', 'Starter', 1000, 'month'], ['pro', 'Pro', 1900, 'month'], ['pro-annuel', 'Pro Annuel', 9900, 'year']] as [$code, $name, $cents, $period]) {
            $this->addSql(
                "INSERT INTO plan (code, name, price_cents, currency, billing_period, active) SELECT ?, ?, ?, 'EUR', ?, 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM plan WHERE code = ?)",
                [$code, $name, $cents, $period, $code],
            );
            $this->addSql('UPDATE plan SET name = ?, price_cents = ?, currency = \'EUR\', billing_period = ?, active = 1 WHERE code = ?', [$name, $cents, $period, $code]);
        }
        $this->addSql("UPDATE plan SET active = 0 WHERE code IN ('classique', 'vip', 'vip-annuel', 'ultra-vip')");

        $this->addSql(<<<'SQL'
            UPDATE subscription s
            JOIN plan old ON old.id = s.plan_id AND old.code = 'ultra-vip'
            JOIN plan p ON p.code = 'pro'
            SET s.plan_id = p.id
            WHERE s.whop_membership_id IS NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE subscription s
            JOIN plan old ON old.id = s.plan_id AND old.code = 'pro'
            JOIN plan p ON p.code = 'ultra-vip'
            SET s.plan_id = p.id
            WHERE s.whop_membership_id IS NULL
            SQL);
        $this->addSql("UPDATE plan SET active = 1 WHERE code IN ('vip', 'ultra-vip')");
        $this->addSql("UPDATE plan SET active = 0 WHERE code IN ('starter', 'pro', 'pro-annuel')");
        $this->addSql('ALTER TABLE analysis_unlock DROP FOREIGN KEY fk_analysis_unlock_user');
        $this->addSql('ALTER TABLE analysis_unlock DROP FOREIGN KEY fk_analysis_unlock_match');
        $this->addSql('DROP TABLE analysis_unlock');
    }
}
