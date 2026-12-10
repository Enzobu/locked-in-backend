<?php

declare(strict_types=1);

namespace App\Device\Application\OpenLockerRemotely;

use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\User;

final readonly class OpenLockerRemotelyCommand
{
    public function __construct(
        public Locker $locker,
        public User $operator,
        // Mandatory: customer stuck, maintenance, cleaning… Kept on the action.
        public string $reason,
    ) {
    }
}
