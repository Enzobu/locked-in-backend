<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Application\Incident\ReservationExtender;
use App\Booking\Application\ResolveIncident\ResolveIncidentCommand;
use App\Booking\Domain\Enum\IncidentResolution;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/admin/incidents/{id}/resolve (#99).
 */
final class ResolveIncidentInput
{
    #[Assert\NotNull]
    public ?IncidentResolution $resolution = null;

    // Shown to the customer in the resolution email, and kept in the audit trail.
    #[Assert\Length(max: 1000)]
    #[Assert\Expression('this.resolution?.value !== "no_action" or (value !== null and value !== "")', message: 'A note is required to close an incident without action.')]
    public ?string $note = null;

    // refunded: amount in cents, absent for everything left.
    #[Assert\Positive]
    #[Assert\Expression('value === null or this.resolution?.value === "refunded"', message: 'refundAmountCents is only for the refunded resolution.')]
    public ?int $refundAmountCents = null;

    // reassigned: the new locker (same company), absent to pick a free one of the same bay and size.
    #[Assert\Positive]
    #[Assert\Expression('value === null or this.resolution?.value === "reassigned"', message: 'lockerId is only for the reassigned resolution.')]
    public ?int $lockerId = null;

    // extended: free extra time, in minutes.
    #[Assert\Range(min: 1, max: ReservationExtender::MAX_EXTENSION_MINUTES)]
    #[Assert\Expression('(this.resolution?.value === "extended") === (value !== null)', message: 'extensionMinutes is required for the extended resolution, and only for it.')]
    public ?int $extensionMinutes = null;

    public function toCommand(User $operator, ?Locker $locker): ResolveIncidentCommand
    {
        return new ResolveIncidentCommand(
            operator: $operator,
            resolution: $this->resolution ?? IncidentResolution::NO_ACTION,
            note: $this->note,
            refundAmountCents: $this->refundAmountCents,
            locker: $locker,
            extensionMinutes: $this->extensionMinutes,
        );
    }
}
