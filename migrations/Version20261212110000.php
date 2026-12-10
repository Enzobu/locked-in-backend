<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Payouts to the companies (#98): their Stripe Connect account and the
 * platform's commission, and the monthly payouts of their share.
 */
final class Version20261212110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Payout accounts of the companies and monthly payouts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE payout (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, period_start DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', period_end DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', currency VARCHAR(3) NOT NULL, sales_cents INT NOT NULL, refunds_cents INT NOT NULL, commission_rate_basis_points INT NOT NULL, commission_cents INT NOT NULL, carried_over_cents INT NOT NULL, amount_cents INT NOT NULL, status VARCHAR(20) NOT NULL, transfer_id VARCHAR(255) DEFAULT NULL, failure_reason VARCHAR(255) DEFAULT NULL, transfer_attempts INT NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', paid_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_payout_status (status), UNIQUE INDEX uniq_payout_company_period (company_id, period_start), INDEX IDX_4E2EA902979B1AD6 (company_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE payout_account (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, provider_account_id VARCHAR(255) DEFAULT NULL, status VARCHAR(20) NOT NULL, commission_rate_basis_points INT NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX uniq_payout_account_company (company_id), UNIQUE INDEX uniq_payout_account_provider (provider_account_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE payout ADD CONSTRAINT FK_4E2EA902979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id)');
        $this->addSql('ALTER TABLE payout_account ADD CONSTRAINT FK_430DA477979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payout DROP FOREIGN KEY FK_4E2EA902979B1AD6');
        $this->addSql('ALTER TABLE payout_account DROP FOREIGN KEY FK_430DA477979B1AD6');
        $this->addSql('DROP TABLE payout');
        $this->addSql('DROP TABLE payout_account');
    }
}
