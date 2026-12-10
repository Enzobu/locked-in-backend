<?php

namespace App\Booking\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardActivity;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardLockerAlert;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardLockerCounts;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardReservationCounts;
use App\Booking\Infrastructure\Api\Dto\Admin\DashboardUpcomingReservation;
use App\Booking\Infrastructure\Api\Provider\Admin\AdminDashboardProvider;

/**
 * Back-office dashboard: counters, occupancy rate, next reservations, locker
 * alerts and recent activity. Restricted to the user's company for operators (#61).
 */
#[ApiResource(
    shortName: 'AdminDashboard',
    operations: [
        new Get(
            uriTemplate: '/admin/dashboard',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminDashboardProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Get the dashboard of the companies in scope',
                description: 'Platform admins get platform-wide figures; operators get the figures of their company only.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminDashboardResource
{
    /**
     * @param list<DashboardUpcomingReservation> $upcomingReservations
     * @param list<DashboardLockerAlert>         $lockerAlerts
     * @param list<DashboardActivity>            $recentActions
     * @param list<DashboardActivity>            $recentEvents
     */
    public function __construct(
        public readonly DashboardLockerCounts $lockers,
        public readonly int $occupancyRate,
        public readonly int $lockerBayCount,
        public readonly int $customerCount,
        public readonly DashboardReservationCounts $reservations,
        public readonly array $upcomingReservations,
        public readonly array $lockerAlerts,
        public readonly array $recentActions,
        public readonly array $recentEvents,
    ) {
    }
}
