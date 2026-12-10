<?php

namespace App\Tests\Double;

use App\Shared\Application\Transaction\TransactionManagerInterface;

/**
 * Runs the operation directly and records whether a transaction was open.
 */
final class ImmediateTransactionManager implements TransactionManagerInterface
{
    public bool $inTransaction = false;

    public int $transactions = 0;

    public function transactional(callable $operation): mixed
    {
        ++$this->transactions;
        $this->inTransaction = true;
        try {
            return $operation();
        } finally {
            $this->inTransaction = false;
        }
    }
}
