<?php

namespace App\Identity\Application\PurgeDeactivatedCustomers;

final readonly class PurgeDeactivatedCustomersResult
{
    /**
     * @param list<int>          $anonymized ids of the anonymized customers (or to anonymize, in dry run)
     * @param array<int, string> $skipped    reason, by customer id
     */
    public function __construct(
        public array $anonymized,
        public array $skipped,
    ) {
    }
}
