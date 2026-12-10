<?php

namespace App\Tests\Functional;

use Symfony\Component\HttpFoundation\Response;

/**
 * Dates that do not depend on the time zone (#85): the API refuses a date
 * without an offset, stores every instant in UTC, and returns it in UTC.
 */
final class TimezoneSafeDatesTest extends AbstractApiTestCase
{
    public function testTheDatabaseSessionRunsInUtc(): void
    {
        self::assertSame('+00:00', $this->em->getConnection()->fetchOne('SELECT @@session.time_zone'));
        self::assertSame('UTC', date_default_timezone_get());
    }

    public function testABookingWithAnOffsetIsStoredAndReturnedInUtc(): void
    {
        $this->useInMemoryPaymentGateway();
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();
        $start = $this->future(10, 10);
        $end = $start->modify('+2 hours');
        $kolkata = new \DateTimeZone('+05:30');

        $response = $this->holdSlot($token, (int) $locker->getId(), $start->setTimezone($kolkata), $end->setTimezone($kolkata));
        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode(), $response->getContent(false));
        $id = $response->toArray()['reservationId'];

        // Stored as the UTC wall time.
        $row = $this->em->getConnection()->fetchAssociative('SELECT starts_at, ends_at FROM reservation WHERE id = ?', [$id]);
        self::assertSame($start->format('Y-m-d H:i:s'), $row['starts_at'] ?? null);
        self::assertSame($end->format('Y-m-d H:i:s'), $row['ends_at'] ?? null);

        // Returned in UTC, ISO 8601 with its offset.
        $reservation = $this->authedRequest('GET', '/api/reservations/'.$id, $token)->toArray();
        self::assertSame($start->format('Y-m-d\TH:i:s').'+00:00', $reservation['startsAt']);
        self::assertSame($end->format('Y-m-d\TH:i:s').'+00:00', $reservation['endsAt']);
        // Two hours, whatever the offset sent: 2 x 12 €.
        self::assertSame(2400, $response->toArray()['amountCents']);
    }

    public function testABookingWithoutAnOffsetIsRefused(): void
    {
        $this->useInMemoryPaymentGateway();
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();
        $start = $this->future(10, 10);

        $response = $this->client->request('POST', '/api/payments/intents', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
            'json' => [
                'locker' => (string) $locker->getId(),
                'startsAt' => $start->format('Y-m-d\TH:i:s'),
                'endsAt' => $start->modify('+2 hours')->format(\DATE_ATOM),
                'offSessionConsent' => true,
            ],
        ]);

        // A violation on the field, like every invalid value of a body (#84).
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $violations = $response->toArray(false)['violations'];
        self::assertSame(['startsAt'], array_column($violations, 'propertyPath'));
        self::assertStringContainsString('startsAt must be an ISO 8601 date and time with an offset', $violations[0]['message']);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM reservation'));
    }

    public function testTheBaySearchRefusesAWindowWithoutAnOffset(): void
    {
        $start = $this->future(10, 10);
        $query = http_build_query(['startsAt' => $start->format('Y-m-d\TH:i:s'), 'endsAt' => $start->modify('+2 hours')->format(\DATE_ATOM)]);

        $token = $this->tokenFor($this->createCustomer());
        $response = $this->authedRequest('GET', '/api/locker_bays?'.$query, $token);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('startsAt must be an ISO 8601 date and time with an offset', $response->toArray(false)['detail'] ?? '');
    }

    public function testTheAdminDateFiltersRefuseADateWithoutAnOffset(): void
    {
        $token = $this->tokenFor($this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']));

        foreach (['/api/admin/reservations?from=2026-03-29T10:00:00' => 'from', '/api/admin/audit-log?since=2026-03-29' => 'since'] as $url => $name) {
            $response = $this->authedRequest('GET', $url, $token);
            self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode(), $url);
            self::assertStringContainsString($name.' must be an ISO 8601 date and time with an offset', $response->toArray(false)['detail'] ?? '', $url);
        }

        // With an offset (an unencoded "+" arrives as a space): accepted.
        foreach (['/api/admin/reservations?from=2026-03-29T10:00:00+02:00', '/api/admin/reservations?from=2026-03-29T08:00:00Z', '/api/admin/audit-log?since=2026-03-29T10:00:00%2B02:00'] as $url) {
            self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', $url, $token)->getStatusCode(), $url);
        }
    }
}
