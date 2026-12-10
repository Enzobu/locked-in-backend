<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Customer profile (#78, #65):
 * - pending email, applied once the link sent to it is used;
 * - optional phone number (E.164).
 */
final class Version20261210230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Customer profile: pending email of an email change, phone number';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer ADD pending_email VARCHAR(255) DEFAULT NULL, ADD phone VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer DROP pending_email, DROP phone');
    }
}
