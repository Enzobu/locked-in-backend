<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Terms acceptance and payment consent (#92):
 * - legal_acceptance: version and date of each legal document accepted by a customer;
 * - consent to the off-session charge of the overtime on the reservation.
 */
final class Version20261211110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Legal acceptances of the customers, off-session payment consent on the reservation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE legal_acceptance (id INT AUTO_INCREMENT NOT NULL, customer_id INT NOT NULL, document VARCHAR(32) NOT NULL, version VARCHAR(32) NOT NULL, accepted_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_9680462F9395C3F3 (customer_id), UNIQUE INDEX UNIQ_LEGAL_ACCEPTANCE_VERSION (customer_id, document, version), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE legal_acceptance ADD CONSTRAINT FK_9680462F9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD off_session_consent_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ADD off_session_consent_terms_version VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE legal_acceptance DROP FOREIGN KEY FK_9680462F9395C3F3');
        $this->addSql('DROP TABLE legal_acceptance');
        $this->addSql('ALTER TABLE reservation DROP off_session_consent_at, DROP off_session_consent_terms_version');
    }
}
