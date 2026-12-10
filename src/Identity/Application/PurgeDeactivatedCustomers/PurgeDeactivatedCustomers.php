<?php

namespace App\Identity\Application\PurgeDeactivatedCustomers;

use App\Identity\Application\AnonymizeCustomer\AnonymizeCustomer;
use App\Identity\Domain\Exception\AccountDeletionBlocked;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Payment\Domain\Exception\PaymentGatewayFailure;

/**
 * Scheduled purge: anonymizes the customer accounts deactivated (soft deleted
 * by the back office) for longer than the retention period. An account that
 * cannot be anonymized yet (open reservation, payment provider failure) is
 * skipped and retried on the next run.
 */
final class PurgeDeactivatedCustomers
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly AnonymizeCustomer $anonymizeCustomer,
    ) {
    }

    public function __invoke(PurgeDeactivatedCustomersCommand $command): PurgeDeactivatedCustomersResult
    {
        $anonymized = [];
        $skipped = [];
        $afterId = 0;
        $now = new \DateTimeImmutable();

        do {
            $batch = $this->customers->findDeactivatedNotAnonymized($command->deactivatedBefore, $afterId, self::BATCH_SIZE);

            foreach ($batch as $customer) {
                $id = (int) $customer->getId();
                $afterId = max($afterId, $id);

                if ($command->dryRun) {
                    $anonymized[] = $id;
                    continue;
                }

                try {
                    ($this->anonymizeCustomer)($customer, $now);
                    $anonymized[] = $id;
                } catch (AccountDeletionBlocked|PaymentGatewayFailure $e) {
                    $skipped[$id] = $e->getMessage();
                }
            }
        } while (count($batch) === self::BATCH_SIZE);

        return new PurgeDeactivatedCustomersResult($anonymized, $skipped);
    }
}
