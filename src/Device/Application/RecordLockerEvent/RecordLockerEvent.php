<?php

declare(strict_types=1);

namespace App\Device\Application\RecordLockerEvent;

use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;

/**
 * Records what happened to a command on its way to the device (sent, answered,
 * expired, undeliverable) as a LockerEvent. Called by the WebSocket server.
 */
final class RecordLockerEvent
{
    public function __construct(
        private readonly LockerRepositoryInterface $lockers,
        private readonly LockerEventRepositoryInterface $events,
    ) {
    }

    /**
     * Returns null when the locker no longer exists: the event is dropped.
     */
    public function __invoke(RecordLockerEventCommand $command): ?LockerEvent
    {
        $locker = $this->lockers->findById($command->lockerId);
        if ($locker === null) {
            return null;
        }

        $event = (new LockerEvent())
            ->setLocker($locker)
            ->setType($command->type)
            ->setPayload($command->payload)
            ->setOccurredAt($command->occurredAt);
        $this->events->save($event);

        return $event;
    }
}
