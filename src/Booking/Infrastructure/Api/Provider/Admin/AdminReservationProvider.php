<?php

namespace App\Booking\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationResource;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Reads the reservations made on the lockers inside the user's scope (#61).
 *
 * @implements ProviderInterface<AdminReservationResource>
 */
final class AdminReservationProvider implements ProviderInterface
{
    private const PERIODS = [ReservationRepository::PERIOD_CURRENT, ReservationRepository::PERIOD_UPCOMING, ReservationRepository::PERIOD_PAST];

    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return AdminReservationResource|iterable<AdminReservationResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $lockerId = PaginatedCollection::intFilter($context, 'lockerId');
            $period = PaginatedCollection::stringFilter($context, 'period');
            $period = \in_array($period, self::PERIODS, true) ? $period : null;
            $now = $this->clock->now();

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->reservations->paginateForAdmin($company, $lockerId, $period, $now, $offset, $limit),
                static fn (Reservation $reservation) => AdminReservationResource::fromEntity($reservation),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $reservation = $id !== null ? $this->reservations->findOneForAdmin($id, $company) : null;

        return $reservation !== null ? AdminReservationResource::fromEntity($reservation) : null;
    }
}
