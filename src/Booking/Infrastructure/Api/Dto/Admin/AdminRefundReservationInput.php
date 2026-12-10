<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Application\RefundReservation\RefundReservationCommand;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/admin/reservations/{id}/refund (#88).
 */
final class AdminRefundReservationInput
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 1000)]
    public ?string $reason = null;

    // In cents; absent: everything left to refund.
    #[Assert\Positive]
    public ?int $amountCents = null;

    public function toCommand(User $operator): RefundReservationCommand
    {
        return new RefundReservationCommand($operator, (string) $this->reason, $this->amountCents);
    }
}
