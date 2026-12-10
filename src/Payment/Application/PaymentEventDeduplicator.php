<?php

namespace App\Payment\Application;

use App\Payment\Domain\Repository\ProcessedPaymentEventRepositoryInterface;
use App\Shared\Application\Transaction\TransactionManagerInterface;

/**
 * Handles each provider event once (#82). The event id is recorded and the
 * event handled in one transaction: if the handling fails, nothing is
 * recorded and the provider's next delivery handles it again.
 */
final class PaymentEventDeduplicator
{
    public function __construct(
        private readonly ProcessedPaymentEventRepositoryInterface $processedEvents,
        private readonly TransactionManagerInterface $transactions,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $handle
     *
     * @return array{bool, T|null} [false, null] when the event was already processed,
     *                             [true, result of $handle] otherwise
     */
    public function handleOnce(string $eventId, string $type, callable $handle): array
    {
        return $this->transactions->transactional(function () use ($eventId, $type, $handle): array {
            if (!$this->processedEvents->markProcessed($eventId, $type, new \DateTimeImmutable())) {
                return [false, null];
            }

            return [true, $handle()];
        });
    }
}
