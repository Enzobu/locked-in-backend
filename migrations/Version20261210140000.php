<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Account deletion and purge (#66): records when the personal data of a
 * customer has been erased.
 */
final class Version20261210140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add customer.anonymized_at (GDPR erasure)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer ADD anonymized_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer DROP anonymized_at');
    }
}
