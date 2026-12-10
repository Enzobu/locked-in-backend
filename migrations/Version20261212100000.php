<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Back-office management of the reservations and incidents (#88, #99):
 * - reservation_audit_entry: audit trail of the actions on a reservation
 *   (who, what, why, effect);
 * - incident: problems reported by the customers, with the locker
 *   diagnostics and their resolution;
 * - reservation.refund_requests: number of refunds requested, for the
 *   idempotency key of each partial refund.
 */
final class Version20261212100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reservation audit trail, incidents, refund request counter';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE incident (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, locker_id INT NOT NULL, acknowledged_by_id INT DEFAULT NULL, resolved_by_id INT DEFAULT NULL, type VARCHAR(50) NOT NULL, status VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, diagnostics JSON NOT NULL COMMENT \'(DC2Type:json)\', acknowledged_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', resolution VARCHAR(20) DEFAULT NULL, resolution_note LONGTEXT DEFAULT NULL, resolved_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_incident_status_created_at (status, created_at), INDEX IDX_3D03A11AB83297E7 (reservation_id), INDEX IDX_3D03A11A841CF1E0 (locker_id), INDEX IDX_3D03A11A4DEFF5F (acknowledged_by_id), INDEX IDX_3D03A11A6713A32B (resolved_by_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE reservation_audit_entry (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, actor_user_id INT DEFAULT NULL, actor_customer_id INT DEFAULT NULL, action VARCHAR(50) NOT NULL, actor_type VARCHAR(20) NOT NULL, actor_email VARCHAR(180) DEFAULT NULL, reason LONGTEXT DEFAULT NULL, details JSON NOT NULL COMMENT \'(DC2Type:json)\', occurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_reservation_audit_reservation (reservation_id, occurred_at), INDEX IDX_E00624DBB83297E7 (reservation_id), INDEX IDX_E00624DB859B83FF (actor_user_id), INDEX IDX_E00624DB1719AE38 (actor_customer_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE incident ADD CONSTRAINT FK_3D03A11AB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('ALTER TABLE incident ADD CONSTRAINT FK_3D03A11A841CF1E0 FOREIGN KEY (locker_id) REFERENCES locker (id)');
        $this->addSql('ALTER TABLE incident ADD CONSTRAINT FK_3D03A11A4DEFF5F FOREIGN KEY (acknowledged_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE incident ADD CONSTRAINT FK_3D03A11A6713A32B FOREIGN KEY (resolved_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation_audit_entry ADD CONSTRAINT FK_E00624DBB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('ALTER TABLE reservation_audit_entry ADD CONSTRAINT FK_E00624DB859B83FF FOREIGN KEY (actor_user_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation_audit_entry ADD CONSTRAINT FK_E00624DB1719AE38 FOREIGN KEY (actor_customer_id) REFERENCES customer (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation ADD refund_requests INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE incident DROP FOREIGN KEY FK_3D03A11AB83297E7');
        $this->addSql('ALTER TABLE incident DROP FOREIGN KEY FK_3D03A11A841CF1E0');
        $this->addSql('ALTER TABLE incident DROP FOREIGN KEY FK_3D03A11A4DEFF5F');
        $this->addSql('ALTER TABLE incident DROP FOREIGN KEY FK_3D03A11A6713A32B');
        $this->addSql('ALTER TABLE reservation_audit_entry DROP FOREIGN KEY FK_E00624DBB83297E7');
        $this->addSql('ALTER TABLE reservation_audit_entry DROP FOREIGN KEY FK_E00624DB859B83FF');
        $this->addSql('ALTER TABLE reservation_audit_entry DROP FOREIGN KEY FK_E00624DB1719AE38');
        $this->addSql('DROP TABLE incident');
        $this->addSql('DROP TABLE reservation_audit_entry');
        $this->addSql('ALTER TABLE reservation DROP refund_requests');
    }
}
