<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Locker operations in the admin API (#89):
 * - audit_log_entry: one row per successful write of a back-office user;
 * - last door state of each locker, reported by its board;
 * - reason of a remote opening on the locker action;
 * - number of doors of each board (8 by default, as in the fixtures).
 */
final class Version20261212089000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Audit log of the admin API, door state of the lockers, remote opening reason, door count of the boards';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE audit_log_entry (id INT AUTO_INCREMENT NOT NULL, occurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', actor_id INT NOT NULL, actor_email VARCHAR(180) NOT NULL, company_id INT DEFAULT NULL, method VARCHAR(10) NOT NULL, path VARCHAR(255) NOT NULL, operation VARCHAR(255) NOT NULL, resource VARCHAR(100) NOT NULL, resource_id VARCHAR(64) DEFAULT NULL, status_code INT NOT NULL, payload JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', ip VARCHAR(45) DEFAULT NULL, INDEX idx_audit_log_occurred_at (occurred_at), INDEX idx_audit_log_company (company_id, occurred_at), INDEX idx_audit_log_resource (resource, resource_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE locker ADD door_state VARCHAR(20) DEFAULT \'unknown\' NOT NULL, ADD door_state_changed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE locker_action ADD reason VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE locker_device ADD channel_count SMALLINT UNSIGNED DEFAULT 8 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_log_entry');
        $this->addSql('ALTER TABLE locker DROP door_state, DROP door_state_changed_at');
        $this->addSql('ALTER TABLE locker_device DROP channel_count');
        $this->addSql('ALTER TABLE locker_action DROP reason');
    }
}
