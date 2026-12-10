<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Account security and emails (#60, #62, #63, #64, #90):
 * - account_token: one-time tokens sent by email (hash only);
 * - customer.email_verified_at: an unverified account cannot log in. The
 *   existing accounts are considered verified (created before the rule);
 * - customer.locale: language of the emails;
 * - customer.session_version, user.session_version: bumped on password
 *   change, revokes the JWTs issued before;
 * - customer.birth_date becomes optional; the anonymized accounts lose the
 *   1900-01-01 placeholder.
 */
final class Version20261210151200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Account tokens, email verification, locale and session version (#60, #62, #63, #64, #90)';
    }

    /**
     * DDL only: MariaDB commits implicitly after each statement, a transaction
     * would not make it atomic.
     */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE account_token (id INT AUTO_INCREMENT NOT NULL, customer_id INT DEFAULT NULL, user_id INT DEFAULT NULL, purpose VARCHAR(32) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_69B8784A9395C3F3 (customer_id), INDEX IDX_69B8784AA76ED395 (user_id), UNIQUE INDEX UNIQ_ACCOUNT_TOKEN_HASH (token_hash), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE account_token ADD CONSTRAINT FK_69B8784A9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE account_token ADD CONSTRAINT FK_69B8784AA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE customer ADD email_verified_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ADD locale VARCHAR(5) DEFAULT \'fr\' NOT NULL, ADD session_version INT DEFAULT 1 NOT NULL, CHANGE birth_date birth_date DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('UPDATE customer SET email_verified_at = created_at');
        $this->addSql('UPDATE customer SET birth_date = NULL WHERE anonymized_at IS NOT NULL');
        $this->addSql('ALTER TABLE user ADD session_version INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account_token DROP FOREIGN KEY FK_69B8784A9395C3F3');
        $this->addSql('ALTER TABLE account_token DROP FOREIGN KEY FK_69B8784AA76ED395');
        $this->addSql('DROP TABLE account_token');
        $this->addSql("UPDATE customer SET birth_date = '1900-01-01 00:00:00' WHERE birth_date IS NULL");
        $this->addSql('ALTER TABLE customer DROP email_verified_at, DROP locale, DROP session_version, CHANGE birth_date birth_date DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE user DROP session_version');
    }
}
