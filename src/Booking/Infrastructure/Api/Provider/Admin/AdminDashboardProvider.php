<?php

namespace App\Booking\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardActivity;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardLockerAlert;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardLockerCounts;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardReservationCounts;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardUpcomingReservation;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminDashboardResource;
use App\Booking\Infrastructure\Doctrine\Admin\AdminDashboardQuery;
use App\Identity\Application\AdminScope;
use Symfony\Component\Clock\ClockInterface;

/**
 * Builds the dashboard of the user's scope. List sizes are those of the Twig dashboard.
 *
 * @implements ProviderInterface<AdminDashboardResource>
 */
final class AdminDashboardProvider implements ProviderInterface
{
    private const UPCOMING_RESERVATIONS = 8;
    private const LOCKER_ALERTS = 6;
    private const RECENT_ACTIVITY = 6;

    public function __construct(
        private readonly AdminDashboardQuery $query,
        private readonly AdminScope $scope,
        private readonly ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminDashboardResource
    {
        $company = $this->scope->company();
        $lockers = DashboardLockerCounts::fromCounts($this->query->lockerCountsByStatus($company));

        return new AdminDashboardResource(
            lockers: $lockers,
            occupancyRate: $lockers->occupancyRate(),
            lockerBayCount: $this->query->lockerBayCount($company),
            customerCount: $this->query->customerCount($company),
            reservations: DashboardReservationCounts::fromCounts($this->query->reservationCountsByStatus($company)),
            upcomingReservations: array_map(
                DashboardUpcomingReservation::fromEntity(...),
                $this->query->upcomingReservations($company, $this->clock->now(), self::UPCOMING_RESERVATIONS),
            ),
            lockerAlerts: array_map(DashboardLockerAlert::fromEntity(...), $this->query->lockerAlerts($company, self::LOCKER_ALERTS)),
            recentActions: array_map(DashboardActivity::fromAction(...), $this->query->recentActions($company, self::RECENT_ACTIVITY)),
            recentEvents: array_map(DashboardActivity::fromEvent(...), $this->query->recentEvents($company, self::RECENT_ACTIVITY)),
        );
    }
}
