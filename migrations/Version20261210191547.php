<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * #71: credentials of the locker boards. Existing devices get none: they
 * cannot connect until a secret is issued
 * (POST /api/admin/locker-devices/{id}/rotate-secret).
 */
final class Version20261210191547 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Locker device credentials (secret hash, signing key, issue and revocation dates)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE locker_device ADD secret_hash VARCHAR(64) DEFAULT NULL, ADD signing_key VARCHAR(64) DEFAULT NULL, ADD credentials_issued_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ADD revoked_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE locker_device DROP secret_hash, DROP signing_key, DROP credentials_issued_at, DROP revoked_at');
    }
}
