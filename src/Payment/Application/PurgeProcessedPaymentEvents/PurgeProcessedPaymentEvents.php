<?php

namespace App\Payment\Application\PurgeProcessedPaymentEvents;

use App\Payment\Domain\Repository\ProcessedPaymentEventRepositoryInterface;

/**
 * Forgets the provider events processed before the retention period, so the
 * deduplication table of the webhook (#82) does not grow forever.
 *
 * The retention must outlast every redelivery of an event: Stripe retries a
 * failed delivery for 3 days, and an event can be resent by hand from the
 * dashboard for 30 days (the events API keeps them that long).
 */
final class PurgeProcessedPaymentEvents
{
    public const DEFAULT_RETENTION_DAYS = 30;

    public function __construct(
        private readonly ProcessedPaymentEventRepositoryInterface $processedEvents,
    ) {
    }

    /**
     * @return int how many events were forgotten
     */
    public function __invoke(\DateTimeImmutable $now, int $retentionDays = self::DEFAULT_RETENTION_DAYS): int
    {
        if ($retentionDays < self::DEFAULT_RETENTION_DAYS) {
            throw new \InvalidArgumentException(sprintf('The retention must be at least %d days, the time an event can be resent.', self::DEFAULT_RETENTION_DAYS));
        }

        return $this->processedEvents->deleteProcessedBefore($now->modify(sprintf('-%d days', $retentionDays)));
    }
}
