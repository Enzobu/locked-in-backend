<?php

namespace App\Tests\Functional\Admin;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use App\Tests\Functional\AbstractApiTestCase;

/**
 * Every admin API operation is tagged "admin" (x-apiplatform-tag), so the admin
 * documentation can be exported on its own: GET /api/docs?filter_tags[]=admin
 * or bin/console api:openapi:export --filter-tags=admin (#108).
 */
final class AdminOpenApiTest extends AbstractApiTestCase
{
    public function testAdminDocumentationOnlyContainsTheAdminApi(): void
    {
        $factory = static::getContainer()->get(OpenApiFactoryInterface::class);

        $adminPaths = array_keys($factory(['filter_tags' => ['admin']])->getPaths()->getPaths());
        sort($adminPaths);

        self::assertSame([
            '/api/admin/audit-log',
            '/api/admin/audit-log/{id}',
            '/api/admin/companies',
            '/api/admin/companies/{id}',
            '/api/admin/customers',
            '/api/admin/customers/{id}',
            '/api/admin/customers/{id}/deactivate',
            '/api/admin/customers/{id}/reactivate',
            '/api/admin/dashboard',
            '/api/admin/incidents',
            '/api/admin/incidents/{id}',
            '/api/admin/incidents/{id}/acknowledge',
            '/api/admin/incidents/{id}/resolve',
            '/api/admin/invoices',
            '/api/admin/invoices/{id}',
            '/api/admin/invoices/{id}/pdf',
            '/api/admin/invoices/{id}/send',
            '/api/admin/locker-actions',
            '/api/admin/locker-actions/{id}',
            '/api/admin/locker-bays',
            '/api/admin/locker-bays/{id}',
            '/api/admin/locker-bays/{id}/settings',
            '/api/admin/locker-devices',
            '/api/admin/locker-devices/{id}',
            '/api/admin/locker-devices/{id}/revoke',
            '/api/admin/locker-devices/{id}/rotate-secret',
            '/api/admin/locker-events',
            '/api/admin/locker-events/{id}',
            '/api/admin/lockers',
            '/api/admin/lockers/{id}',
            '/api/admin/lockers/{id}/door',
            '/api/admin/lockers/{id}/open',
            '/api/admin/lockers/{id}/price',
            '/api/admin/login',
            '/api/admin/logout',
            '/api/admin/me',
            '/api/admin/password/forgot',
            '/api/admin/password/reset',
            '/api/admin/payout-accounts',
            '/api/admin/payout-accounts/{companyId}',
            '/api/admin/payout-accounts/{companyId}/commission',
            '/api/admin/payout-accounts/{companyId}/onboarding-link',
            '/api/admin/payout-accounts/{companyId}/refresh',
            '/api/admin/payouts',
            '/api/admin/payouts/{id}',
            '/api/admin/reservations',
            '/api/admin/reservations/export',
            '/api/admin/reservations/{id}',
            '/api/admin/reservations/{id}/cancel',
            '/api/admin/reservations/{id}/close',
            '/api/admin/reservations/{id}/overtime-reminder',
            '/api/admin/reservations/{id}/refund',
            '/api/admin/reservations/{id}/timeline',
            '/api/admin/revenue',
            '/api/admin/specifications',
            '/api/admin/specifications/{id}',
            '/api/admin/token/refresh',
            '/api/admin/users',
            '/api/admin/users/{id}',
            '/api/admin/users/{id}/deactivate',
            '/api/admin/users/{id}/reactivate',
        ], $adminPaths);

        $allPaths = array_keys($factory([])->getPaths()->getPaths());
        $untagged = array_filter($allPaths, static fn (string $path) => str_starts_with($path, '/api/admin') && !\in_array($path, $adminPaths, true));
        self::assertSame([], array_values($untagged));
    }
}
