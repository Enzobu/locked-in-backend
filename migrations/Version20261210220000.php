<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Booking notifications (#90, #93):
 * - last end-of-reservation reminder sent, so none is sent twice;
 * - push tokens of the customers' devices (FCM);
 * - push notification preferences of the customers.
 */
final class Version20261210220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Booking notifications: last reminder sent, push devices, notification preferences';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification_preferences (id INT AUTO_INCREMENT NOT NULL, customer_id INT NOT NULL, reservation_reminders TINYINT(1) DEFAULT 1 NOT NULL, reservation_updates TINYINT(1) DEFAULT 1 NOT NULL, updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_3CAA95B49395C3F3 (customer_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE push_device (id INT AUTO_INCREMENT NOT NULL, customer_id INT NOT NULL, token VARCHAR(512) NOT NULL, platform VARCHAR(10) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', last_registered_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_229567AE9395C3F3 (customer_id), UNIQUE INDEX uniq_push_device_token (token), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE notification_preferences ADD CONSTRAINT FK_3CAA95B49395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE push_device ADD CONSTRAINT FK_229567AE9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD last_reminder VARCHAR(20) DEFAULT \'none\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification_preferences DROP FOREIGN KEY FK_3CAA95B49395C3F3');
        $this->addSql('ALTER TABLE push_device DROP FOREIGN KEY FK_229567AE9395C3F3');
        $this->addSql('DROP TABLE notification_preferences');
        $this->addSql('DROP TABLE push_device');
        $this->addSql('ALTER TABLE reservation DROP last_reminder');
    }
}
