<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Application\AdminCloseReservation\AdminCloseReservationCommand;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/admin/reservations/{id}/close (#88).
 */
final class AdminCloseReservationInput
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 1000)]
    public ?string $reason = null;

    // true: no overtime is charged.
    #[Assert\Type('bool')]
    public ?bool $waiveOvertime = null;

    public function toCommand(User $operator): AdminCloseReservationCommand
    {
        return new AdminCloseReservationCommand($operator, (string) $this->reason, $this->waiveOvertime ?? false);
    }
}
