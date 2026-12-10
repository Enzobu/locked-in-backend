<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stripe webhook hardening (#82):
 * - processed_payment_event: ids of the provider events already handled
 *   (deduplication), indexed by date for the purge;
 * - dispute status and id on the reservation (charge.dispute.*);
 * - indexes for the lookup of a reservation by payment id.
 */
final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Webhook hardening: processed payment events, reservation disputes, payment id indexes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE processed_payment_event (event_id VARCHAR(255) NOT NULL, type VARCHAR(100) NOT NULL, processed_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_processed_payment_event_processed_at (processed_at), PRIMARY KEY(event_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE reservation ADD dispute_status VARCHAR(50) DEFAULT \'none\' NOT NULL, ADD dispute_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_reservation_payment_intent ON reservation (payment_intent_id)');
        $this->addSql('CREATE INDEX idx_reservation_overtime_payment_intent ON reservation (overtime_payment_intent_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE processed_payment_event');
        $this->addSql('DROP INDEX idx_reservation_payment_intent ON reservation');
        $this->addSql('DROP INDEX idx_reservation_overtime_payment_intent ON reservation');
        $this->addSql('ALTER TABLE reservation DROP dispute_status, DROP dispute_id');
    }
}
