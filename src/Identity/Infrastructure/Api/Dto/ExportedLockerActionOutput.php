<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Device\Domain\Entity\LockerAction;

/**
 * A locker action (opening…) requested by the customer, in the data export.
 */
final class ExportedLockerActionOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $lockerId,
        public readonly ?int $reservationId,
        public readonly ?string $type,
        public readonly string $status,
        public readonly ?\DateTimeImmutable $requestedAt,
        public readonly ?\DateTimeImmutable $processedAt,
    ) {
    }

    public static function fromEntity(LockerAction $action): self
    {
        return new self(
            id: $action->getId(),
            lockerId: $action->getLocker()?->getId(),
            reservationId: $action->getReservation()?->getId(),
            type: $action->getType()?->value,
            status: $action->getStatus()->value,
            requestedAt: $action->getRequestedAt(),
            processedAt: $action->getProcessedAt(),
        );
    }
}
