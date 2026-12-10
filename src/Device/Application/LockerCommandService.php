<?php

declare(strict_types=1);

namespace App\Device\Application;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Port\LockerCommandResult;
use App\Device\Domain\Port\LockerGatewayInterface;

final class LockerCommandService
{
    public function __construct(
        private readonly LockerGatewayInterface $lockerGateway,
    ) {
    }

    public function open(Locker $locker): LockerCommandResult
    {
        return $this->lockerGateway->open($locker);
    }
}
