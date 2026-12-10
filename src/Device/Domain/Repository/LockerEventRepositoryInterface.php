<?php

declare(strict_types=1);

namespace App\Device\Domain\Repository;

use App\Device\Domain\Entity\LockerEvent;

/**
 * Persistence contract for the events reported around a locker's device.
 * Implemented by the Doctrine repository in Infrastructure.
 */
interface LockerEventRepositoryInterface
{
    /**
     * Persists the event and flushes the unit of work.
     */
    public function save(LockerEvent $event): void;
}
