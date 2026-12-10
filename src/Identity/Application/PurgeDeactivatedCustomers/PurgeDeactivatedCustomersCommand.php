<?php

namespace App\Identity\Application\PurgeDeactivatedCustomers;

final readonly class PurgeDeactivatedCustomersCommand
{
    public function __construct(
        // Accounts deactivated at or before this date are anonymized.
        public \DateTimeImmutable $deactivatedBefore,
        public bool $dryRun = false,
    ) {
    }
}
