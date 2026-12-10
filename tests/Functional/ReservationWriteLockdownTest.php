<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * #59: statuses and amounts of a reservation are only changed by the server.
 */
final class ReservationWriteLockdownTest extends AbstractApiTestCase
{
    private const MERGE_PATCH = 'application/merge-patch+json';

    /**
     * @param array<string, mixed> $extra
     */
    private function book(string $token, int $lockerId, array $extra = []): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->authedRequest('POST', '/api/reservations', $token, [
            'locker' => '/api/lockers/'.$lockerId,
            'startsAt' => $this->iso($this->future(1, 10)),
            'endsAt' => $this->iso($this->future(1, 12)),
        ] + $extra);
    }

    private function reservationCount(): int
    {
        $this->em->clear();

        return (int) $this->em->getRepository(Reservation::class)
            ->createQueryBuilder('r')->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();
    }

    public function testCreationRefusesServerManagedFields(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();

        foreach ([
            ['status' => 'confirmed'],
            ['paymentStatus' => 'succeeded'],
            ['plannedAmountCents' => 0],
            ['customer' => '/api/customers/1'],
        ] as $field) {
            self::assertSame(Response::HTTP_BAD_REQUEST, $this->book($token, $locker->getId(), $field)->getStatusCode(), json_encode($field, JSON_THROW_ON_ERROR));
        }

        self::assertSame(0, $this->reservationCount());
    }

    public function testCreationReturnsAPendingUnpaidReservation(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();

        $response = $this->book($token, $locker->getId());

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('/api/reservations/'.$body['id'], $body['@id']);
        self::assertSame($locker->getId(), $body['locker']['id']);
        self::assertSame('RES-'.$body['id'], $body['publicForm']);
        self::assertSame('pending', $body['status']);
        self::assertSame('unpaid', $body['paymentStatus']);
        self::assertArrayNotHasKey('customer', $body);
    }

    public function testUnknownLockerIsABadRequest(): void
    {
        $token = $this->tokenFor($this->createCustomer());

        $response = $this->authedRequest('POST', '/api/reservations', $token, [
            'locker' => '/api/lockers/999999',
            'startsAt' => $this->iso($this->future(1, 10)),
            'endsAt' => $this->iso($this->future(1, 12)),
        ]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame('Locker not found.', $response->toArray(false)['detail']);
    }

    public function testPatchRefusesAnythingButTheStatus(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $id = $this->book($token, $this->createLocker()->getId())->toArray()['id'];

        foreach ([['paymentStatus' => 'succeeded'], ['plannedAmountCents' => 0], ['endsAt' => $this->iso($this->future(5))]] as $field) {
            $response = $this->authedRequest('PATCH', '/api/reservations/'.$id, $token, $field, self::MERGE_PATCH);
            self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode(), json_encode($field, JSON_THROW_ON_ERROR));
        }

        $this->em->clear();
        $reservation = $this->em->find(Reservation::class, $id);
        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(PaymentStatus::UNPAID, $reservation->getPaymentStatus());
    }

    public function testReservationsCannotBeDeleted(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $id = $this->book($token, $this->createLocker()->getId())->toArray()['id'];

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->authedRequest('DELETE', '/api/reservations/'.$id, $token)->getStatusCode());
        self::assertSame(1, $this->reservationCount());
    }

    public function testCustomersOnlySeeTheirOwnReservations(): void
    {
        $alice = $this->tokenFor($this->createCustomer('alice@test.com'));
        $bob = $this->tokenFor($this->createCustomer('bob@test.com'));
        $locker = $this->createLocker();
        $id = $this->book($alice, $locker->getId())->toArray()['id'];

        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', '/api/reservations/'.$id, $bob)->getStatusCode());
        self::assertSame(
            Response::HTTP_NOT_FOUND,
            $this->authedRequest('PATCH', '/api/reservations/'.$id, $bob, ['status' => 'cancelled'], self::MERGE_PATCH)->getStatusCode(),
        );
        self::assertSame(0, $this->authedRequest('GET', '/api/reservations', $bob)->toArray()['totalItems']);

        $collection = $this->authedRequest('GET', '/api/reservations', $alice)->toArray();
        self::assertSame(1, $collection['totalItems']);
        self::assertSame($id, $collection['member'][0]['id']);
    }

    /**
     * #75: only a paid reservation that is not closed yet can be closed.
     */
    public function testACancelledReservationCannotBeClosed(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $id = $this->book($token, $this->createLocker()->getId())->toArray()['id'];
        $this->authedRequest('PATCH', '/api/reservations/'.$id, $token, ['status' => 'cancelled'], self::MERGE_PATCH);

        $response = $this->authedRequest('POST', '/api/reservations/'.$id.'/close', $token);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        $this->em->clear();
        self::assertSame(ReservationStatus::CANCELLED, $this->em->find(Reservation::class, $id)->getStatus());
    }

    public function testClosingAnUnknownReservationIsNotFound(): void
    {
        $token = $this->tokenFor($this->createCustomer());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('POST', '/api/reservations/999999/close', $token)->getStatusCode());
    }
}
