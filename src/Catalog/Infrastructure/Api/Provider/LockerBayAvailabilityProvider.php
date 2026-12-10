<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Port\LockerAvailabilityInterface;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\LockerAvailabilityOutput;
use App\Catalog\Infrastructure\Api\LockerBaySearchFilters;
use App\Catalog\Infrastructure\Api\Resource\LockerBayAvailabilityResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Psr\Clock\ClockInterface;

/**
 * Availability of the lockers of a bay over a window (#94). Three queries: the
 * bay, its lockers, and the lockers holding a slot (Booking, through the port).
 *
 * @implements ProviderInterface<LockerBayAvailabilityResource>
 */
final class LockerBayAvailabilityProvider implements ProviderInterface
{
    public function __construct(
        private readonly LockerBayRepository $bays,
        private readonly LockerRepository $lockers,
        private readonly LockerAvailabilityInterface $availability,
        private readonly ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?LockerBayAvailabilityResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $bay = $id !== null ? $this->bays->findById($id) : null;
        if ($bay === null) {
            return null;
        }

        [$startsAt, $endsAt] = CatalogHttpErrors::call(function () use ($context): array {
            $window = LockerBaySearchFilters::window($context, required: true);
            \assert($window !== null);
            $this->availability->assertSearchableWindow($window[0], $window[1], $this->clock->now());

            return $window;
        });

        $lockers = $this->lockers->findInBay(
            $bay,
            LockerBaySearchFilters::specificationId($context),
            LockerBaySearchFilters::rechargeable($context),
        );
        $unavailability = $this->availability->unavailabilityOf($lockers, $startsAt, $endsAt);

        $outputs = [];
        foreach ($lockers as $locker) {
            $outputs[] = LockerAvailabilityOutput::fromLocker($locker, $unavailability[(int) $locker->getId()] ?? null);
        }
        $durationMinutes = LockerBay::durationMinutes($startsAt, $endsAt);

        return new LockerBayAvailabilityResource(
            id: (int) $bay->getId(),
            startsAt: $startsAt,
            endsAt: $endsAt,
            durationMinutes: $durationMinutes,
            durationAllowed: $bay->acceptsDuration($durationMinutes),
            availableLockers: \count(array_filter($outputs, static fn (LockerAvailabilityOutput $output): bool => $output->available)),
            lockers: $outputs,
        );
    }
}
