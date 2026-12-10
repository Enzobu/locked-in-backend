<?php

declare(strict_types=1);

namespace App\Device\Application\OpenLocker;

use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Port\LockerCommandResult;
use App\Device\Domain\Port\LockerGatewayInterface;
use App\Device\Domain\Repository\LockerActionRepositoryInterface;

/**
 * Sends an "open" command to a locker and records the attempt as a LockerAction
 * (who, when, outcome). Access rules (reservation, payment, time slot) are the
 * caller's responsibility: Booking's OpenReservationLocker (#58).
 */
final class OpenLocker
{
    public function __construct(
        private readonly LockerGatewayInterface $lockerGateway,
        private readonly LockerActionRepositoryInterface $lockerActions,
    ) {
    }

    /**
     * Returns the gateway result whatever the outcome: a failure or a timeout is a
     * business outcome, recorded on the action, not an exception.
     */
    public function __invoke(OpenLockerCommand $command): LockerCommandResult
    {
        return $this->open($command)->result;
    }

    /**
     * Same as __invoke(), with the action recorded.
     */
    public function open(OpenLockerCommand $command): LockerOpening
    {
        $action = (new LockerAction())
            ->setLocker($command->locker)
            ->setType(LockerActionType::OPEN)
            ->setRequestedByCustomer($command->requestedBy)
            ->setRequestedByUser($command->requestedByUser)
            ->setReason($command->reason)
            ->setReservation($command->reservation)
            ->setStatus(LockerActionStatus::PENDING);
        $this->lockerActions->save($action);

        try {
            $result = $this->lockerGateway->open($command->locker);
        } catch (\Throwable $e) {
            // The command may not have reached the device: keep a trace, then let it bubble up.
            $this->complete($action, LockerActionStatus::FAILED, $e->getMessage());

            throw $e;
        }

        $this->complete(
            $action,
            $result->isSuccessful() ? LockerActionStatus::SUCCESS : LockerActionStatus::FAILED,
            $result->isSuccessful() ? null : ($result->error ?? $result->outcome->value),
        );

        return new LockerOpening($action, $result);
    }

    private function complete(LockerAction $action, LockerActionStatus $status, ?string $error): void
    {
        $action
            ->setStatus($status)
            ->setProcessedAt(new \DateTimeImmutable())
            ->setErrorMessage($error);
        $this->lockerActions->save($action);
    }
}
