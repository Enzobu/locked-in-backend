<?php

namespace App\Booking\Application\Audit;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Entity\ReservationAuditEntry;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;

/**
 * Who asks for an action on a reservation: a back-office user or the
 * customer. Builds the matching audit entry (#88).
 */
final readonly class Actor
{
    private function __construct(
        public ?User $user,
        public ?Customer $customer,
    ) {
    }

    public static function backOffice(User $user): self
    {
        return new self($user, null);
    }

    public static function customer(Customer $customer): self
    {
        return new self(null, $customer);
    }

    public function isBackOffice(): bool
    {
        return $this->user !== null;
    }

    /**
     * @param array<string, scalar|null> $details
     */
    public function entry(Reservation $reservation, ReservationAuditAction $action, ?string $reason, array $details, \DateTimeImmutable $now): ReservationAuditEntry
    {
        return $this->user !== null
            ? ReservationAuditEntry::byBackOffice($reservation, $action, $this->user, $reason, $details, $now)
            : ReservationAuditEntry::byCustomer($reservation, $action, $this->customer ?? throw new \LogicException('An actor is a user or a customer.'), $reason, $details, $now);
    }
}
