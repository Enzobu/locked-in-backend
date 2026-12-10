<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * #59: statuses and amounts of a reservation are only changed by the server.
 * A reservation is created by POST /api/payments/intents only, and changed by
 * its actions (cancel, open, close, overtime-payment): no generic write.
 */
final class ReservationWriteLockdownTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->useInMemoryPaymentGateway();
    }

    private function book(string $token, int $lockerId): int
    {
        return $this->holdSlot($token, $lockerId, $this->future(1, 10), $this->future(1, 12))->toArray()['reservationId'];
    }

    private function reservationCount(): int
    {
        $this->em->clear();

        return (int) $this->em->getRepository(Reservation::class)
            ->createQueryBuilder('r')->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * POST /api/reservations let a customer hold a slot without paying, until
     * the expiry (#59): it is removed.
     */
    public function testThereIsNoGenericCreation(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();

        foreach ([[], ['status' => 'confirmed', 'paymentStatus' => 'succeeded']] as $extra) {
            $response = $this->authedRequest('POST', '/api/reservations', $token, [
                'locker' => '/api/lockers/'.$locker->getId(),
                'startsAt' => $this->iso($this->future(1, 10)),
                'endsAt' => $this->iso($this->future(1, 12)),
            ] + $extra);
            self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
        }

        self::assertSame(0, $this->reservationCount());
    }

    public function testTheSlotIsHeldByAPendingReservationAwaitingPayment(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();

        $id = $this->book($token, $locker->getId());

        $body = $this->authedRequest('GET', '/api/reservations/'.$id, $token)->toArray();
        self::assertSame('/api/reservations/'.$id, $body['@id']);
        self::assertSame($locker->getId(), $body['locker']['id']);
        self::assertSame('RES-'.$id, $body['publicForm']);
        self::assertSame('pending', $body['status']);
        self::assertSame('requires_payment_method', $body['paymentStatus']);
        self::assertArrayNotHasKey('customer', $body);
    }

    public function testThereIsNoGenericUpdateNorDeletion(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $id = $this->book($token, $this->createLocker()->getId());

        foreach ([['status' => 'cancelled'], ['paymentStatus' => 'succeeded'], ['plannedAmountCents' => 0], ['endsAt' => $this->iso($this->future(5))]] as $field) {
            foreach (['PATCH', 'PUT'] as $method) {
                $response = $this->authedRequest($method, '/api/reservations/'.$id, $token, $field, $method === 'PATCH' ? 'application/merge-patch+json' : null);
                self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode(), $method.' '.json_encode($field, JSON_THROW_ON_ERROR));
            }
        }
        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->authedRequest('DELETE', '/api/reservations/'.$id, $token)->getStatusCode());

        $this->em->clear();
        $reservation = $this->em->find(Reservation::class, $id);
        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
        self::assertSame(1, $this->reservationCount());
    }

    public function testCustomersOnlySeeTheirOwnReservations(): void
    {
        $alice = $this->tokenFor($this->createCustomer('alice@test.com'));
        $bob = $this->tokenFor($this->createCustomer('bob@test.com'));
        $locker = $this->createLocker();
        $id = $this->book($alice, $locker->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', '/api/reservations/'.$id, $bob)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('POST', '/api/reservations/'.$id.'/cancel', $bob)->getStatusCode());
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
        $id = $this->book($token, $this->createLocker()->getId());
        $this->authedRequest('POST', '/api/reservations/'.$id.'/cancel', $token);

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
