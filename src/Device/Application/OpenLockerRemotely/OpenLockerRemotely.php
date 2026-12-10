<?php

declare(strict_types=1);

namespace App\Device\Application\OpenLockerRemotely;

use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\OpenLocker\LockerOpening;
use App\Device\Application\OpenLocker\OpenLockerCommand;
use App\Device\Domain\Exception\MissingOpeningReason;

/**
 * A back-office user opens a locker without a reservation (#89): customer
 * stuck, maintenance. No reservation rule applies, not even the status of
 * the locker (an out-of-order locker is opened for maintenance), but the
 * reason is mandatory and the attempt is recorded as a LockerAction with
 * the user and the reason, whatever its outcome. The access to the locker
 * (company scope) is checked by the caller.
 */
final class OpenLockerRemotely
{
    public const REASON_MIN_LENGTH = 3;
    public const REASON_MAX_LENGTH = 500;

    public function __construct(
        private readonly OpenLocker $openLocker,
    ) {
    }

    /**
     * @throws MissingOpeningReason
     */
    public function __invoke(OpenLockerRemotelyCommand $command): LockerOpening
    {
        $reason = trim($command->reason);
        $length = mb_strlen($reason);
        if ($length < self::REASON_MIN_LENGTH || $length > self::REASON_MAX_LENGTH) {
            throw MissingOpeningReason::create(self::REASON_MIN_LENGTH, self::REASON_MAX_LENGTH);
        }

        return $this->openLocker->open(new OpenLockerCommand(
            locker: $command->locker,
            requestedByUser: $command->operator,
            reason: $reason,
        ));
    }
}
