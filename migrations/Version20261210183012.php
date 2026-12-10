<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * #70: locker boards become entities (locker_device, one per board, attached
 * to a bay) and a locker is wired to a door of a board (device_id, channel).
 * locker.hardware_id is dropped. The former free-text locker.device_id cannot
 * be converted: every locker is unwired and must be wired again
 * (PUT /api/admin/lockers/{id}/door). Nothing is in production yet.
 */
final class Version20261210183012 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Locker devices and door wiring (device + channel), drop locker.hardware_id';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE locker_device (id INT AUTO_INCREMENT NOT NULL, locker_bay_id INT NOT NULL, identifier VARCHAR(100) NOT NULL, last_seen_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_B43B0595628F1120 (locker_bay_id), UNIQUE INDEX uniq_locker_device_identifier (identifier), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE locker_device ADD CONSTRAINT FK_B43B0595628F1120 FOREIGN KEY (locker_bay_id) REFERENCES locker_bay (id)');
        $this->addSql('DROP INDEX uniq_locker_hardware_id ON locker');
        $this->addSql('UPDATE locker SET device_id = NULL');
        $this->addSql('ALTER TABLE locker ADD channel SMALLINT UNSIGNED DEFAULT NULL, DROP hardware_id, CHANGE device_id device_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE locker ADD CONSTRAINT FK_1E067DC094A4C7D4 FOREIGN KEY (device_id) REFERENCES locker_device (id)');
        $this->addSql('CREATE INDEX IDX_1E067DC094A4C7D4 ON locker (device_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_locker_device_channel ON locker (device_id, channel)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE locker DROP FOREIGN KEY FK_1E067DC094A4C7D4');
        $this->addSql('DROP INDEX IDX_1E067DC094A4C7D4 ON locker');
        $this->addSql('DROP INDEX uniq_locker_device_channel ON locker');
        $this->addSql('UPDATE locker SET device_id = NULL');
        $this->addSql('ALTER TABLE locker ADD hardware_id VARCHAR(64) DEFAULT NULL, DROP channel, CHANGE device_id device_id VARCHAR(100) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_locker_hardware_id ON locker (hardware_id)');
        $this->addSql('ALTER TABLE locker_device DROP FOREIGN KEY FK_B43B0595628F1120');
        $this->addSql('DROP TABLE locker_device');
    }
}
