<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Application\CreateReservation\CreateReservationCommand;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/reservations. Only the slot can be chosen: status and
 * amounts are set by the server.
 */
final class CreateReservationInput
{
    // IRI ("/api/lockers/12") or id of the locker.
    #[Assert\NotBlank(message: 'locker is required.', normalizer: 'trim')]
    public ?string $locker = null;

    #[Assert\NotNull(message: 'startsAt is required.')]
    public ?\DateTimeImmutable $startsAt = null;

    #[Assert\NotNull(message: 'endsAt is required.')]
    #[Assert\GreaterThan(propertyPath: 'startsAt', message: 'endsAt must be greater than startsAt.')]
    public ?\DateTimeImmutable $endsAt = null;

    /**
     * Only called on a validated input.
     *
     * @return CreateReservationCommand|null null when the locker reference is not a locker IRI or id
     */
    public function toCommand(Customer $customer): ?CreateReservationCommand
    {
        $lockerId = LockerReference::toId($this->locker);
        if ($lockerId === null) {
            return null;
        }

        return new CreateReservationCommand(
            customer: $customer,
            lockerId: $lockerId,
            startsAt: $this->startsAt ?? throw new \LogicException('startsAt must be validated before building the command.'),
            endsAt: $this->endsAt ?? throw new \LogicException('endsAt must be validated before building the command.'),
        );
    }
}
