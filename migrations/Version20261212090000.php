<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Invoices and credit notes (#91): the documents, and the last number given
 * in each series (FA-<year>, AV-<year>), incremented under a row lock.
 */
final class Version20261212090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Invoices and credit notes, and their number series';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE invoice (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, customer_id INT NOT NULL, company_id INT NOT NULL, credited_invoice_id INT DEFAULT NULL, type VARCHAR(20) NOT NULL, purpose VARCHAR(20) NOT NULL, number VARCHAR(32) NOT NULL, document_key VARCHAR(100) NOT NULL, issued_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', payment_id VARCHAR(255) DEFAULT NULL, refund_id VARCHAR(255) DEFAULT NULL, currency VARCHAR(3) NOT NULL, amount_excluding_tax_cents INT NOT NULL, vat_amount_cents INT NOT NULL, amount_including_tax_cents INT NOT NULL, vat_rate_basis_points INT NOT NULL, description VARCHAR(255) NOT NULL, service_starts_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', service_ends_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', seller JSON NOT NULL COMMENT \'(DC2Type:json)\', buyer JSON NOT NULL COMMENT \'(DC2Type:json)\', emailed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_invoice_customer_issued_at (customer_id, issued_at), INDEX idx_invoice_company_issued_at (company_id, issued_at), INDEX idx_invoice_emailed_at (emailed_at), UNIQUE INDEX uniq_invoice_number (number), UNIQUE INDEX uniq_invoice_document_key (document_key), INDEX IDX_90651744B83297E7 (reservation_id), INDEX IDX_906517449395C3F3 (customer_id), INDEX IDX_90651744979B1AD6 (company_id), INDEX IDX_906517446A17B032 (credited_invoice_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE invoice_sequence (series VARCHAR(20) NOT NULL, last_number INT NOT NULL, PRIMARY KEY(series)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE invoice ADD CONSTRAINT FK_90651744B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('ALTER TABLE invoice ADD CONSTRAINT FK_906517449395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id)');
        $this->addSql('ALTER TABLE invoice ADD CONSTRAINT FK_90651744979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id)');
        $this->addSql('ALTER TABLE invoice ADD CONSTRAINT FK_906517446A17B032 FOREIGN KEY (credited_invoice_id) REFERENCES invoice (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_90651744B83297E7');
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_906517449395C3F3');
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_90651744979B1AD6');
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_906517446A17B032');
        $this->addSql('DROP TABLE invoice');
        $this->addSql('DROP TABLE invoice_sequence');
    }
}
