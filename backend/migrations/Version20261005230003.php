<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute les colonnes de réinitialisation de mot de passe sur app_user.
 * NOTE : la version auto-générée par doctrine:migrations:diff contenait
 * aussi des DROP TABLE sur player_career_stats/player_head_to_head/
 * player_snapshot (tables lues en SQL brut, non mappées en entités Doctrine
 * -> faux positifs de l'outil de diff) et une bascule de schéma Stripe->Whop
 * sur plan/subscription (changement volontaire mais pas encore validé pour
 * la prod) : ces deux parties ont été retirées volontairement de cette
 * migration, qui ne fait que ce qui est nécessaire pour débloquer la
 * connexion (mot de passe oublié).
 */
final class Version20261005230003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute reset_password_token_hash et reset_password_token_expires_at sur app_user';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD reset_password_token_hash VARCHAR(64) DEFAULT NULL, ADD reset_password_token_expires_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP reset_password_token_hash, DROP reset_password_token_expires_at');
    }
}
