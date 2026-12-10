<?php

namespace App\Tests\Unit\Device\Application;

use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Repository\LockerActionRepositoryInterface;

final class InMemoryLockerActionRepository implements LockerActionRepositoryInterface
{
    /** @var list<LockerAction> */
    public array $actions = [];

    /** @var list<LockerActionStatus> status of the action at each save */
    public array $savedStatuses = [];

    public function save(LockerAction $action): void
    {
        $this->savedStatuses[] = $action->getStatus();
        if (!\in_array($action, $this->actions, true)) {
            $this->actions[] = $action;
        }
    }
}
