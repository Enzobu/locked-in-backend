<?php

namespace App\Booking\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationTimelineResource;
use App\Booking\Infrastructure\Doctrine\Admin\AdminReservationTimelineQuery;

/**
 * @implements ProviderInterface<AdminReservationTimelineResource>
 */
final class AdminReservationTimelineProvider implements ProviderInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminReservationTimelineQuery $timeline,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminReservationTimelineResource
    {
        $reservation = $this->scoped->reservation($uriVariables);

        return new AdminReservationTimelineResource((int) $reservation->getId(), $this->timeline->entries($reservation));
    }
}
