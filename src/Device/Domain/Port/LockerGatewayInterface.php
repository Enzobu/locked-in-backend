<?php

declare(strict_types=1);

namespace App\Device\Domain\Port;

use App\Catalog\Domain\Entity\Locker;

interface LockerGatewayInterface
{
    public function open(Locker $locker): LockerCommandResult;
}
