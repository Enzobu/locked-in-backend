<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Locker bay search (#94):
 * - address of the bay itself, filled with the address of its company for the
 *   existing bays (what the app displayed until now);
 * - indexes for the search by distance (bounding box) and by city.
 */
final class Version20261210210094 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Locker bay address and search indexes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE locker_bay ADD address_number VARCHAR(20) DEFAULT NULL, ADD address_street VARCHAR(255) DEFAULT NULL, ADD address_postal_code VARCHAR(20) DEFAULT NULL, ADD address_city VARCHAR(255) DEFAULT NULL, ADD address_country VARCHAR(255) DEFAULT NULL, ADD address_complement VARCHAR(255) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE locker_bay b
            INNER JOIN company c ON c.id = b.company_id
            INNER JOIN address a ON a.id = c.address_id
            SET b.address_number = a.number,
                b.address_street = a.street,
                b.address_city = a.city,
                b.address_country = a.country,
                b.address_complement = a.complement
            SQL);
        $this->addSql('CREATE INDEX idx_locker_bay_coordinates ON locker_bay (latitude, longitude)');
        $this->addSql('CREATE INDEX idx_locker_bay_city ON locker_bay (address_city)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_locker_bay_coordinates ON locker_bay');
        $this->addSql('DROP INDEX idx_locker_bay_city ON locker_bay');
        $this->addSql('ALTER TABLE locker_bay DROP address_number, DROP address_street, DROP address_postal_code, DROP address_city, DROP address_country, DROP address_complement');
    }
}
