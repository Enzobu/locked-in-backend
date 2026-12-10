<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Application\AdminCancelReservation\AdminCancelReservationCommand;
use App\Booking\Application\CancelReservation\CancellationRefund;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/admin/reservations/{id}/cancel (#88).
 */
final class AdminCancelReservationInput
{
    // Why the reservation is cancelled, kept in the audit trail.
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 1000)]
    public ?string $reason = null;

    // policy (default): the customer cancellation policy; full; none; partial (with refundAmountCents).
    #[Assert\Choice(choices: CancellationRefund::MODES)]
    public ?string $refund = null;

    #[Assert\Positive]
    #[Assert\Expression('this.refund !== "partial" or value !== null', message: 'A partial refund needs refundAmountCents.')]
    #[Assert\Expression('this.refund === "partial" or value === null', message: 'refundAmountCents is only for a partial refund.')]
    public ?int $refundAmountCents = null;

    public function toCommand(User $operator): AdminCancelReservationCommand
    {
        $refund = match ($this->refund) {
            CancellationRefund::FULL => CancellationRefund::full(),
            CancellationRefund::NONE => CancellationRefund::none(),
            CancellationRefund::PARTIAL => CancellationRefund::partial((int) $this->refundAmountCents),
            default => CancellationRefund::policy(),
        };

        return new AdminCancelReservationCommand($operator, (string) $this->reason, $refund);
    }
}
