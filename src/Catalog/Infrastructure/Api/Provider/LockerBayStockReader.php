<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;
use App\Catalog\Domain\Port\LockerAvailabilityInterface;
use App\Catalog\Infrastructure\Api\Dto\LockerBaySizeOutput;
use App\Catalog\Infrastructure\Api\Dto\LockerStockOutput;
use App\Catalog\Infrastructure\Api\LockerBaySearchFilters;
use App\Catalog\Infrastructure\Api\Resource\LockerBayResource;
use App\Catalog\Infrastructure\Api\Resource\SpecificationResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;
use App\Catalog\Infrastructure\Doctrine\Search\LockerBayCatalogQuery;
use App\Catalog\Infrastructure\Doctrine\Search\LockerBaySearch;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Psr\Clock\ClockInterface;

/**
 * Builds the locker bay search from the query filters and reads one page of
 * bays with their stock (#94). The availability rules come from Booking
 * (LockerAvailabilityInterface): validity of the window, unbookable statuses,
 * lockers holding a slot.
 */
final class LockerBayStockReader
{
    public function __construct(
        private readonly LockerBayCatalogQuery $query,
        private readonly LockerBayRepository $bays,
        private readonly LockerAvailabilityInterface $availability,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws InvalidAvailabilityWindow
     */
    public function searchFor(array $context, ?int $lockerBayId = null): LockerBaySearch
    {
        $now = $this->clock->now();
        $window = LockerBaySearchFilters::window($context);

        if ($window !== null) {
            [$startsAt, $endsAt] = $window;
            $this->availability->assertSearchableWindow($startsAt, $endsAt, $now);
            $durationMinutes = LockerBay::durationMinutes($startsAt, $endsAt);
        } else {
            // "Available now": no reservation covers this instant. No duration to check.
            [$startsAt, $endsAt] = [$now, $now->modify('+1 second')];
            $durationMinutes = null;
        }

        $item = $lockerBayId !== null;

        return new LockerBaySearch(
            heldLockerIds: $this->availability->lockersHoldingSlot($startsAt, $endsAt),
            unbookableStatuses: array_map(static fn (LockerStatus $status): string => $status->value, $this->availability->unbookableStatuses()),
            durationMinutes: $durationMinutes,
            lockerBayId: $lockerBayId,
            text: $item ? null : PaginatedCollection::stringFilter($context, LockerBaySearchFilters::TEXT),
            city: $item ? null : PaginatedCollection::stringFilter($context, LockerBaySearchFilters::CITY),
            near: $item ? null : LockerBaySearchFilters::near($context),
            specificationId: LockerBaySearchFilters::specificationId($context),
            rechargeable: LockerBaySearchFilters::rechargeable($context),
            onlyAvailable: !$item && PaginatedCollection::boolFilter($context, LockerBaySearchFilters::AVAILABLE),
            includeBaysWithoutLocker: $item,
        );
    }

    /**
     * @return array{0: list<LockerBayResource>, 1: int}
     */
    public function read(LockerBaySearch $search, int $offset, ?int $limit): array
    {
        [$rows, $total] = $this->query->search($search, $offset, $limit);
        $ids = array_column($rows, 'id');
        $bays = $this->bays->findWithCompanyByIds($ids);
        $sizes = $this->query->sizes($search, $ids);

        $resources = [];
        foreach ($rows as $row) {
            $bay = $bays[$row['id']] ?? null;
            if ($bay === null) {
                continue; // deleted between the two queries
            }

            $resources[] = LockerBayResource::fromEntity(
                $bay,
                new LockerStockOutput($row['totalLockers'], $row['availableLockers'], $row['minPriceCents'], $row['maxPriceCents']),
                array_map(static fn (array $size): LockerBaySizeOutput => new LockerBaySizeOutput(
                    new SpecificationResource(
                        id: $size['id'],
                        width: $size['width'],
                        height: $size['height'],
                        depth: $size['depth'],
                        material: $size['material'],
                        name: $size['name'],
                        rechargeable: $size['rechargeable'],
                    ),
                    new LockerStockOutput($size['totalLockers'], $size['availableLockers'], $size['minPriceCents'], $size['maxPriceCents']),
                ), $sizes[$row['id']] ?? []),
                $row['distanceKm'],
            );
        }

        return [$resources, $total];
    }
}
