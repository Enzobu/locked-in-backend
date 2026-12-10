<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Initial schema: creates every table mapped by the ORM, plus the
 * messenger_messages table of the Doctrine Messenger transport (#79).
 *
 * Replaces the previous migrations (Version20260403095459, Version20260614211415,
 * Version20260614220000), which assumed a schema already created by
 * doctrine:schema:update and could not run on an empty database. A database
 * built before #79 must be aligned once, see docs/database.md.
 */
final class Version20261210110833 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema (tables mapped by the ORM and messenger_messages)';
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
        $this->addSql(<<<'SQL'
            CREATE TABLE address (
              id INT AUTO_INCREMENT NOT NULL,
              customer_id INT DEFAULT NULL,
              number VARCHAR(20) DEFAULT NULL,
              city VARCHAR(255) NOT NULL,
              country VARCHAR(255) NOT NULL,
              street VARCHAR(255) NOT NULL,
              complement VARCHAR(255) DEFAULT NULL,
              INDEX IDX_D4E6F819395C3F3 (customer_id),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE company (
              id INT AUTO_INCREMENT NOT NULL,
              address_id INT NOT NULL,
              name VARCHAR(255) NOT NULL,
              siret VARCHAR(255) NOT NULL,
              siren VARCHAR(255) NOT NULL,
              ape VARCHAR(255) NOT NULL,
              juridic_form VARCHAR(255) NOT NULL,
              phone VARCHAR(50) NOT NULL,
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              INDEX IDX_4FBF094FF5B7AF75 (address_id),
              UNIQUE INDEX uniq_company_siret (siret),
              UNIQUE INDEX uniq_company_siren (siren),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE customer (
              id INT AUTO_INCREMENT NOT NULL,
              email VARCHAR(255) NOT NULL,
              roles JSON NOT NULL COMMENT '(DC2Type:json)',
              password VARCHAR(255) NOT NULL,
              firstname VARCHAR(255) NOT NULL,
              lastname VARCHAR(255) NOT NULL,
              birth_date DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              is_deleted TINYINT(1) DEFAULT 0 NOT NULL,
              deleted_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              stripe_customer_id VARCHAR(255) DEFAULT NULL,
              UNIQUE INDEX UNIQ_CUSTOMER_EMAIL (email),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE locker (
              id INT AUTO_INCREMENT NOT NULL,
              specification_id INT NOT NULL,
              locker_bay_id INT NOT NULL,
              number INT NOT NULL,
              hardware_id VARCHAR(64) DEFAULT NULL,
              price_cents INT NOT NULL,
              status VARCHAR(50) NOT NULL,
              last_seen_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              device_id VARCHAR(100) DEFAULT NULL,
              INDEX IDX_1E067DC0908E2FFE (specification_id),
              INDEX IDX_1E067DC0628F1120 (locker_bay_id),
              UNIQUE INDEX uniq_locker_bay_number (locker_bay_id, number),
              UNIQUE INDEX uniq_locker_hardware_id (hardware_id),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE locker_action (
              id INT AUTO_INCREMENT NOT NULL,
              locker_id INT NOT NULL,
              reservation_id INT DEFAULT NULL,
              requested_by_user_id INT DEFAULT NULL,
              requested_by_customer_id INT DEFAULT NULL,
              type VARCHAR(50) NOT NULL,
              status VARCHAR(50) NOT NULL,
              requested_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              processed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              error_message LONGTEXT DEFAULT NULL,
              INDEX IDX_FAD83F89841CF1E0 (locker_id),
              INDEX IDX_FAD83F89B83297E7 (reservation_id),
              INDEX IDX_FAD83F89A2DD2669 (requested_by_user_id),
              INDEX IDX_FAD83F8953A8D223 (requested_by_customer_id),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE locker_bay (
              id INT AUTO_INCREMENT NOT NULL,
              company_id INT NOT NULL,
              name VARCHAR(255) NOT NULL,
              latitude NUMERIC(10, 7) NOT NULL,
              longitude NUMERIC(10, 7) NOT NULL,
              max_duration INT DEFAULT NULL,
              min_duration INT DEFAULT NULL,
              overtime_surcharge_percent INT DEFAULT 0 NOT NULL,
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              INDEX IDX_2A77C338979B1AD6 (company_id),
              UNIQUE INDEX uniq_company_locker_bay_name (company_id, name),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE locker_event (
              id INT AUTO_INCREMENT NOT NULL,
              locker_id INT NOT NULL,
              reservation_id INT DEFAULT NULL,
              type VARCHAR(100) NOT NULL,
              payload JSON DEFAULT NULL COMMENT '(DC2Type:json)',
              occurred_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              INDEX IDX_92EF0D57841CF1E0 (locker_id),
              INDEX IDX_92EF0D57B83297E7 (reservation_id),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE reservation (
              id INT AUTO_INCREMENT NOT NULL,
              customer_id INT NOT NULL,
              locker_id INT NOT NULL,
              starts_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              ends_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              status VARCHAR(50) NOT NULL,
              planned_amount_cents INT NOT NULL,
              currency VARCHAR(3) NOT NULL,
              payment_intent_id VARCHAR(255) DEFAULT NULL,
              payment_status VARCHAR(50) NOT NULL,
              actual_ends_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              overtime_minutes INT NOT NULL,
              overtime_amount_cents INT NOT NULL,
              overtime_payment_intent_id VARCHAR(255) DEFAULT NULL,
              overtime_payment_status VARCHAR(50) NOT NULL,
              cancelled_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              refund_id VARCHAR(255) DEFAULT NULL,
              refund_status VARCHAR(50) DEFAULT 'none' NOT NULL,
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              INDEX IDX_42C849559395C3F3 (customer_id),
              INDEX IDX_42C84955841CF1E0 (locker_id),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE specification (
              id INT AUTO_INCREMENT NOT NULL,
              width INT NOT NULL,
              height INT NOT NULL,
              depth INT NOT NULL,
              material VARCHAR(255) NOT NULL,
              name VARCHAR(255) NOT NULL,
              is_rechargeable TINYINT(1) DEFAULT 0 NOT NULL,
              UNIQUE INDEX uniq_specification_name (name),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE user (
              id INT AUTO_INCREMENT NOT NULL,
              company_id INT NOT NULL,
              email VARCHAR(180) NOT NULL,
              roles JSON NOT NULL COMMENT '(DC2Type:json)',
              password VARCHAR(255) NOT NULL,
              firstname VARCHAR(255) NOT NULL,
              lastname VARCHAR(255) NOT NULL,
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              is_deleted TINYINT(1) DEFAULT 0 NOT NULL,
              deleted_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              INDEX IDX_8D93D649979B1AD6 (company_id),
              UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL (email),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
              id BIGINT AUTO_INCREMENT NOT NULL,
              body LONGTEXT NOT NULL,
              headers LONGTEXT NOT NULL,
              queue_name VARCHAR(190) NOT NULL,
              created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              available_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
              delivered_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
              INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (
                queue_name, available_at, delivered_at,
                id
              ),
              PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              address
            ADD
              CONSTRAINT FK_D4E6F819395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              company
            ADD
              CONSTRAINT FK_4FBF094FF5B7AF75 FOREIGN KEY (address_id) REFERENCES address (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker
            ADD
              CONSTRAINT FK_1E067DC0908E2FFE FOREIGN KEY (specification_id) REFERENCES specification (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker
            ADD
              CONSTRAINT FK_1E067DC0628F1120 FOREIGN KEY (locker_bay_id) REFERENCES locker_bay (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_action
            ADD
              CONSTRAINT FK_FAD83F89841CF1E0 FOREIGN KEY (locker_id) REFERENCES locker (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_action
            ADD
              CONSTRAINT FK_FAD83F89B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_action
            ADD
              CONSTRAINT FK_FAD83F89A2DD2669 FOREIGN KEY (requested_by_user_id) REFERENCES user (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_action
            ADD
              CONSTRAINT FK_FAD83F8953A8D223 FOREIGN KEY (requested_by_customer_id) REFERENCES customer (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_bay
            ADD
              CONSTRAINT FK_2A77C338979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_event
            ADD
              CONSTRAINT FK_92EF0D57841CF1E0 FOREIGN KEY (locker_id) REFERENCES locker (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              locker_event
            ADD
              CONSTRAINT FK_92EF0D57B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              reservation
            ADD
              CONSTRAINT FK_42C849559395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              reservation
            ADD
              CONSTRAINT FK_42C84955841CF1E0 FOREIGN KEY (locker_id) REFERENCES locker (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              user
            ADD
              CONSTRAINT FK_8D93D649979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE address DROP FOREIGN KEY FK_D4E6F819395C3F3');
        $this->addSql('ALTER TABLE company DROP FOREIGN KEY FK_4FBF094FF5B7AF75');
        $this->addSql('ALTER TABLE locker DROP FOREIGN KEY FK_1E067DC0908E2FFE');
        $this->addSql('ALTER TABLE locker DROP FOREIGN KEY FK_1E067DC0628F1120');
        $this->addSql('ALTER TABLE locker_action DROP FOREIGN KEY FK_FAD83F89841CF1E0');
        $this->addSql('ALTER TABLE locker_action DROP FOREIGN KEY FK_FAD83F89B83297E7');
        $this->addSql('ALTER TABLE locker_action DROP FOREIGN KEY FK_FAD83F89A2DD2669');
        $this->addSql('ALTER TABLE locker_action DROP FOREIGN KEY FK_FAD83F8953A8D223');
        $this->addSql('ALTER TABLE locker_bay DROP FOREIGN KEY FK_2A77C338979B1AD6');
        $this->addSql('ALTER TABLE locker_event DROP FOREIGN KEY FK_92EF0D57841CF1E0');
        $this->addSql('ALTER TABLE locker_event DROP FOREIGN KEY FK_92EF0D57B83297E7');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849559395C3F3');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955841CF1E0');
        $this->addSql('ALTER TABLE user DROP FOREIGN KEY FK_8D93D649979B1AD6');
        $this->addSql('DROP TABLE address');
        $this->addSql('DROP TABLE company');
        $this->addSql('DROP TABLE customer');
        $this->addSql('DROP TABLE locker');
        $this->addSql('DROP TABLE locker_action');
        $this->addSql('DROP TABLE locker_bay');
        $this->addSql('DROP TABLE locker_event');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE specification');
        $this->addSql('DROP TABLE user');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
