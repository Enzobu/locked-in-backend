<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Reservation lifecycle (#73, #74, #75, #76):
 * - payment method of the initial payment, charged off session for the overtime;
 * - number and date of the overtime charge attempts (idempotency key, retries);
 * - refunded amount;
 * - indexes for the overlap check on a locker and for the scheduled jobs.
 */
final class Version20261210200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reservation lifecycle: payment method, overtime charge attempts, refunded amount, lifecycle indexes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE reservation ADD payment_method_id VARCHAR(255) DEFAULT NULL, ADD overtime_charge_attempts INT DEFAULT 0 NOT NULL, ADD overtime_charge_attempted_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ADD refund_amount_cents INT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE INDEX idx_reservation_locker_window ON reservation (locker_id, starts_at, ends_at)');
        $this->addSql('CREATE INDEX idx_reservation_status_ends_at ON reservation (status, ends_at)');
        $this->addSql('CREATE INDEX idx_reservation_status_created_at ON reservation (status, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_reservation_locker_window ON reservation');
        $this->addSql('DROP INDEX idx_reservation_status_ends_at ON reservation');
        $this->addSql('DROP INDEX idx_reservation_status_created_at ON reservation');
        $this->addSql('ALTER TABLE reservation DROP payment_method_id, DROP overtime_charge_attempts, DROP overtime_charge_attempted_at, DROP refund_amount_cents');
    }
}
