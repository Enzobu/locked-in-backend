<?php

namespace App\Payment\Domain\Repository;

interface ProcessedPaymentEventRepositoryInterface
{
    /**
     * Records the event as processed, in the current transaction. Returns
     * false, without writing, when it was already recorded. A concurrent
     * delivery of the same event waits for the first one's transaction, then
     * gets false.
     */
    public function markProcessed(string $eventId, string $type, \DateTimeImmutable $processedAt): bool;

    /**
     * Forgets the events processed before the date. Returns how many were deleted.
     */
    public function deleteProcessedBefore(\DateTimeImmutable $before): int;
}
