<?php

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Every database session runs in UTC (#85): NOW(), CURRENT_TIMESTAMP and the
 * TIMESTAMP conversions of MariaDB agree with the dates written by PHP
 * (UtcDateTimeImmutableType), whatever the time zone of the database server.
 */
#[AsMiddleware]
final class UtcSessionMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class ($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                $connection->exec("SET time_zone = '+00:00'");

                return $connection;
            }
        };
    }
}
