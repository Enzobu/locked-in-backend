<?php

declare(strict_types=1);

namespace App\Device\Domain\Repository;

use App\Device\Domain\Entity\LockerAction;

/**
 * Persistence contract used by the Device use cases.
 * Implemented by the Doctrine repository in Infrastructure.
 */
interface LockerActionRepositoryInterface
{
    /**
     * Persists the action and flushes the unit of work.
     */
    public function save(LockerAction $action): void;
}
