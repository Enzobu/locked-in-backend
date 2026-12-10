<?php

namespace App\Tests\Functional;

use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

/**
 * #56, #57, #59: guard on the write surface of the API. Every route under
 * /api that accepts something other than GET is listed here on purpose; a new
 * write route must be added to the list explicitly, with its access checks.
 */
final class ApiWriteSurfaceTest extends AbstractApiTestCase
{
    /**
     * Route name => reason it is allowed to write.
     */
    private const ALLOWED_WRITE_ROUTES = [
        'api_login' => 'customer login (JSON login, throttled)',
        'api_admin_login' => 'back office login (JSON login, throttled)',
        'api_customer_register' => 'public registration (rate limited, generic answer, #62)',
        'api_customer_verify_email' => 'emailed one-time token (rate limited, #62)',
        'api_customer_resend_verification' => 'public, generic answer (rate limited, #62)',
        'api_password_forgot' => 'public, generic answer (rate limited, #63)',
        'api_password_reset' => 'emailed one-time token (rate limited, #63)',
        'api_admin_password_forgot' => 'public, generic answer (rate limited, #63)',
        'api_admin_password_reset' => 'emailed one-time token (rate limited, #63)',
        'api_token_refresh' => 'refresh token, rotated (#67)',
        'api_logout' => 'revokes the given refresh token only (#67)',
        'api_admin_token_refresh' => 'refresh token, rotated (#67)',
        'api_admin_logout' => 'revokes the given refresh token only (#67)',
        '_api_/customers_patch' => 'profile of the authenticated customer only',
        'api_customer_change_password' => 'password of the authenticated customer only',
        'api_customer_confirm_email_change' => 'email change of the authenticated customer only, with the emailed token (#65)',
        'api_customer_delete' => 'GDPR deletion of the authenticated customer only (#66)',
        'api_customer_accept_legal_terms' => 'legal terms acceptance of the authenticated customer only (#92)',
        'api_reservations_open' => 'opening of an owned, active reservation only (#58)',
        // Admin API (#108): ^/api/admin requires ROLE_OPERATOR (security.yaml).
        '_api_/admin/companies_post' => 'admin API',
        '_api_/admin/companies/{id}_patch' => 'admin API',
        '_api_/admin/locker-bays_post' => 'admin API',
        '_api_/admin/locker-bays/{id}_patch' => 'admin API',
        'api_admin_locker_bays_settings' => 'admin API',
        '_api_/admin/lockers_post' => 'admin API',
        '_api_/admin/lockers/{id}_patch' => 'admin API',
        'api_admin_lockers_price' => 'admin API',
        '_api_/admin/locker-devices_post' => 'admin API',
        'api_admin_lockers_door' => 'admin API',
        'api_admin_locker_devices_rotate_secret' => 'admin API',
        'api_admin_locker_devices_revoke' => 'admin API',
        '_api_/admin/locker-devices/{id}_patch' => 'admin API (#89)',
        '_api_/admin/locker-devices/{id}_delete' => 'admin API (#89)',
        'api_admin_lockers_open' => 'admin API, remote opening (#89)',
        '_api_/admin/specifications_post' => 'admin API (#89)',
        '_api_/admin/specifications/{id}_patch' => 'admin API (#89)',
        '_api_/admin/specifications/{id}_delete' => 'admin API (#89)',
        '_api_/admin/customers/{id}_patch' => 'admin API',
        'api_admin_customers_deactivate' => 'admin API',
        'api_admin_customers_reactivate' => 'admin API',
        '_api_/admin/users_post' => 'admin API',
        '_api_/admin/users/{id}_patch' => 'admin API',
        'api_admin_users_deactivate' => 'admin API',
        'api_admin_users_reactivate' => 'admin API',
        'api_admin_reservations_cancel' => 'admin API, company scoped (#88)',
        'api_admin_reservations_refund' => 'admin API, company scoped (#88)',
        'api_admin_reservations_close' => 'admin API, company scoped (#88)',
        'api_admin_reservations_overtime_reminder' => 'admin API, company scoped (#88)',
        'api_admin_incidents_acknowledge' => 'admin API, company scoped (#99)',
        'api_admin_incidents_resolve' => 'admin API, company scoped (#99)',
        'api_reservations_incidents_report' => 'incident on an owned reservation only (#99)',
        'api_incidents_fallback' => 'fallback on an owned incident only (#99)',
        'api_admin_invoices_send' => 'admin API (#91)',
        'api_admin_payout_accounts_onboarding' => 'admin API (#98)',
        'api_admin_payout_accounts_refresh' => 'admin API (#98)',
        'api_admin_payout_accounts_commission' => 'admin API, ROLE_ADMIN (#98)',
        'api_reservations_cancel' => 'cancellation of an owned reservation only (#76)',
        'api_reservations_close' => 'closing of an owned reservation only',
        'api_reservations_overtime_payment' => 'payment of the unpaid overtime of an owned reservation only (#75)',
        'api_payments_create_intent' => 'payment of a new reservation',
        'api_stripe_webhook' => 'Stripe events, signature checked',
        'api_push_devices_register' => 'push token of the authenticated customer\'s device (#93)',
        'api_push_devices_unregister' => 'only a token of the authenticated customer is removed (#93)',
        'api_notification_preferences_update' => 'push preferences of the authenticated customer (#93)',
    ];

    public function testOnlyTheExpectedWriteRoutesExistUnderApi(): void
    {
        $router = static::getContainer()->get(RouterInterface::class);

        $writeRoutes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (preg_match('#^/api(/|$)#', $route->getPath()) !== 1) {
                continue;
            }
            $methods = $route->getMethods();
            // No method constraint means every method is accepted.
            if ($methods === [] || array_diff($methods, ['GET', 'HEAD']) !== []) {
                $writeRoutes[] = $name;
            }
        }

        sort($writeRoutes);
        $expected = array_keys(self::ALLOWED_WRITE_ROUTES);
        sort($expected);

        self::assertSame($expected, $writeRoutes);
    }

    public function testDeviceJournalIsNeitherReadableNorWritable(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $action = (new LockerAction())
            ->setLocker($locker)
            ->setType(LockerActionType::OPEN)
            ->setRequestedByCustomer($customer)
            ->setRequestedAt(new \DateTimeImmutable());
        $this->em->persist($action);
        $this->em->flush();
        $token = $this->tokenFor($customer);

        $requests = [];
        foreach (['/api/locker_actions', '/api/locker_events'] as $collection) {
            $requests[] = ['GET', $collection];
            $requests[] = ['POST', $collection];
            foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
                $requests[] = [$method, $collection.'/'.$action->getId()];
            }
        }

        foreach ($requests as [$method, $url]) {
            $status = $this->authedRequest($method, $url, $token, ['type' => 'open'], $method === 'PATCH' ? 'application/merge-patch+json' : null)->getStatusCode();
            self::assertContains($status, [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], $method.' '.$url);
        }

        $this->em->clear();
        self::assertNotNull($this->em->find(LockerAction::class, $action->getId()));
        self::assertSame(0, $this->em->getRepository(LockerEvent::class)->count([]));
    }
}
