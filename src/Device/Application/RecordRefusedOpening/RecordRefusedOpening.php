<?php

declare(strict_types=1);

namespace App\Device\Application\RecordRefusedOpening;

use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Repository\LockerActionRepositoryInterface;

/**
 * Records an opening request refused by the access rules (#58): no command is
 * sent to the device, but the attempt is kept in the locker's journal.
 */
final class RecordRefusedOpening
{
    public function __construct(
        private readonly LockerActionRepositoryInterface $lockerActions,
    ) {
    }

    public function __invoke(RecordRefusedOpeningCommand $command): LockerAction
    {
        $action = (new LockerAction())
            ->setLocker($command->locker)
            ->setType(LockerActionType::OPEN)
            ->setRequestedByCustomer($command->requestedBy)
            ->setReservation($command->reservation)
            ->setStatus(LockerActionStatus::REFUSED)
            ->setProcessedAt(new \DateTimeImmutable())
            ->setErrorMessage($command->reason);
        $this->lockerActions->save($action);

        return $action;
    }
}
