<?php

namespace App\Payment\Application\SyncInvoices;

final readonly class SyncInvoicesResult
{
    public function __construct(
        // Documents issued.
        public int $issued,
        // Documents emailed after a failed email.
        public int $emailed,
        // 1 when a reservation failed and stopped the run.
        public int $failed,
    ) {
    }
}
