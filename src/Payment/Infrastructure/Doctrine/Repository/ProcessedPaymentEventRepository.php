<?php

namespace App\Payment\Infrastructure\Doctrine\Repository;

use App\Payment\Domain\Repository\ProcessedPaymentEventRepositoryInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * INSERT IGNORE on the primary key rather than persist() and flush(): a
 * duplicate is a normal outcome here, and a unique constraint violation
 * would close the entity manager.
 */
final class ProcessedPaymentEventRepository implements ProcessedPaymentEventRepositoryInterface
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function markProcessed(string $eventId, string $type, \DateTimeImmutable $processedAt): bool
    {
        $inserted = $this->connection->executeStatement(
            'INSERT IGNORE INTO processed_payment_event (event_id, type, processed_at) VALUES (?, ?, ?)',
            [$eventId, $type, $processedAt],
            [Types::STRING, Types::STRING, Types::DATETIME_IMMUTABLE],
        );

        return $inserted > 0;
    }

    public function deleteProcessedBefore(\DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM processed_payment_event WHERE processed_at < ?',
            [$before],
            [Types::DATETIME_IMMUTABLE],
        );
    }
}
