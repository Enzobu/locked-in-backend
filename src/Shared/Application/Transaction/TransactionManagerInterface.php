<?php

namespace App\Shared\Application\Transaction;

/**
 * Runs a unit of work atomically. Lets a use case hold a lock and write
 * without depending on Doctrine.
 */
interface TransactionManagerInterface
{
    /**
     * Runs $operation in a transaction, flushes pending writes and commits;
     * rolls back and rethrows if $operation throws.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactional(callable $operation): mixed;
}
