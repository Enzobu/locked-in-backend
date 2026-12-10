<?php

namespace App\Tests\Functional;

use App\Catalog\Domain\Enum\LockerStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Booking guard (#73): anti double-booking, booking window (no start in the
 * past, 90 days ahead at most), min/max duration, unbookable lockers. A slot
 * is booked with POST /api/payments/intents, the only creation path (#59).
 */
final class ReservationGuardTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->useInMemoryPaymentGateway();
    }

    private function book(string $token, int $lockerId, \DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        return $this->holdSlot($token, $lockerId, $start, $end)->getStatusCode();
    }

    public function testValidBookingIsAccepted(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $status = $this->book($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));

        self::assertSame(Response::HTTP_CREATED, $status);
    }

    public function testOverlappingBookingIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $this->book($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));
        $status = $this->book($token, $locker->getId(), $this->future(1, 11), $this->future(1, 13));

        self::assertSame(Response::HTTP_CONFLICT, $status);
    }

    public function testAdjacentBookingIsAccepted(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $this->book($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));
        $status = $this->book($token, $locker->getId(), $this->future(1, 12), $this->future(1, 14));

        self::assertSame(Response::HTTP_CREATED, $status);
    }

    public function testTooShortDurationIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker(minDuration: 60);
        $token = $this->tokenFor($customer);

        $status = $this->book($token, $locker->getId(), $this->future(1, 10), $this->future(1, 10)->modify('+30 minutes'));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $status);
    }

    public function testTooLongDurationIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker(maxDuration: 120);
        $token = $this->tokenFor($customer);

        $status = $this->book($token, $locker->getId(), $this->future(1, 8), $this->future(1, 14));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $status);
    }

    public function testUnbookableLockerIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker(status: LockerStatus::OUT_OF_ORDER);
        $token = $this->tokenFor($customer);

        $status = $this->book($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));

        self::assertSame(Response::HTTP_CONFLICT, $status);
    }

    public function testAStartInThePastIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $response = $this->holdSlot($token, $locker->getId(), new \DateTimeImmutable('-1 hour'), new \DateTimeImmutable('+1 hour'));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('startsAt must not be in the past.', $response->toArray(false)['detail']);
    }

    public function testASlotStartingNowIsAccepted(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $status = $this->book($token, $locker->getId(), new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+2 hours'));

        self::assertSame(Response::HTTP_CREATED, $status);
    }

    public function testASlotTooFarAheadIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $status = $this->book($token, $locker->getId(), $this->future(91, 10), $this->future(91, 12));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $status);
    }

    /**
     * The window of a reservation cannot be changed (#59: a paid reservation
     * could be extended for free): there is no generic write on a reservation.
     */
    public function testReschedulingIsImpossible(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $id = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray()['reservationId'];

        $patch = $this->authedRequest(
            'PATCH',
            '/api/reservations/'.$id,
            $token,
            ['startsAt' => $this->iso($this->future(1, 14)), 'endsAt' => $this->iso($this->future(1, 16))],
            'application/merge-patch+json',
        );
        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $patch->getStatusCode());

        $after = $this->authedRequest('GET', '/api/reservations/'.$id, $token)->toArray();
        self::assertSame($this->iso($this->future(1, 10)), $after['startsAt']);
        self::assertSame($this->iso($this->future(1, 12)), $after['endsAt']);
    }
}
