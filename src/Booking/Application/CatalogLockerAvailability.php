<?php

namespace App\Booking\Application;

use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Repository\HeldSlotsInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerUnavailability;
use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;
use App\Catalog\Domain\Port\LockerAvailabilityInterface;

/**
 * Booking's answer to Catalog's availability questions (#94): the rules of
 * ReservationAvailabilityChecker (#73), applied to many lockers at once and
 * without lock. A locker reported available can still be taken before the
 * customer books it: the booking checks again under the locker lock.
 */
final class CatalogLockerAvailability implements LockerAvailabilityInterface
{
    public function __construct(
        private readonly ReservationAvailabilityChecker $checker,
        private readonly HeldSlotsInterface $heldSlots,
    ) {
    }

    public function assertSearchableWindow(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, \DateTimeImmutable $now): void
    {
        try {
            $this->checker->assertValidWindow($startsAt, $endsAt, $now);
        } catch (InvalidBookingWindow $e) {
            throw InvalidAvailabilityWindow::because($e->getMessage(), $e);
        }
    }

    public function unbookableStatuses(): array
    {
        return ReservationAvailabilityChecker::unbookableStatuses();
    }

    public function lockersHoldingSlot(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): array
    {
        return $this->heldSlots->lockerIdsHoldingSlot($startsAt, $endsAt);
    }

    public function unavailabilityOf(array $lockers, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): array
    {
        $ids = array_values(array_filter(array_map(static fn (Locker $locker): ?int => $locker->getId(), $lockers)));
        $held = array_flip($this->heldSlots->lockerIdsHoldingSlot($startsAt, $endsAt, $ids));
        $minutes = LockerBay::durationMinutes($startsAt, $endsAt);

        $result = [];
        foreach ($lockers as $locker) {
            // Same order as ReservationAvailabilityChecker::assertBookable().
            $result[(int) $locker->getId()] = match (true) {
                !ReservationAvailabilityChecker::isInService($locker) => LockerUnavailability::OUT_OF_SERVICE,
                $locker->getLockerBay()?->acceptsDuration($minutes) === false => LockerUnavailability::DURATION_NOT_ALLOWED,
                isset($held[$locker->getId()]) => LockerUnavailability::BOOKED,
                default => null,
            };
        }

        return $result;
    }
}
