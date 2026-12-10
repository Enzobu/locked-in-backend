<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;

/**
 * A recent locker action (command sent to a locker) or event (reported by a
 * locker). Details: /admin/locker-actions and /admin/locker-events.
 */
final class DashboardActivity
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $type,
        public readonly ?string $status,
        public readonly ?AdminLockerReference $locker,
        public readonly ?\DateTimeImmutable $at,
    ) {
    }

    public static function fromAction(LockerAction $action): self
    {
        $locker = $action->getLocker();

        return new self(
            $action->getId(),
            $action->getType()?->value,
            $action->getStatus()->value,
            $locker !== null ? AdminLockerReference::fromEntity($locker) : null,
            $action->getRequestedAt(),
        );
    }

    public static function fromEvent(LockerEvent $event): self
    {
        $locker = $event->getLocker();

        return new self(
            $event->getId(),
            $event->getType()?->value,
            null,
            $locker !== null ? AdminLockerReference::fromEntity($locker) : null,
            $event->getOccurredAt(),
        );
    }
}
