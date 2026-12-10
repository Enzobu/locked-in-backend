<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cancellation (POST /api/reservations/{id}/cancel, #76): frees the slot,
 * cancels the pending payment, blocks illegal transitions.
 */
final class ReservationLifecycleTest extends AbstractApiTestCase
{
    private InMemoryPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = $this->useInMemoryPaymentGateway();
    }

    private function cancel(string $token, int $id): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->authedRequest('POST', '/api/reservations/'.$id.'/cancel', $token);
    }

    public function testCancellationFreesTheSlotAndCancelsThePendingPayment(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $a = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray();

        self::assertSame(
            Response::HTTP_CONFLICT,
            $this->holdSlot($token, $locker->getId(), $this->future(1, 11), $this->future(1, 13))->getStatusCode(),
        );

        $response = $this->cancel($token, $a['reservationId']);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('cancelled', $body['status']);
        self::assertSame('none', $body['refundStatus']);
        self::assertSame(0, $body['refundAmountCents']);
        self::assertNotNull($body['cancelledAt']);
        self::assertSame([$a['paymentIntentId']], $this->gateway->callsTo('cancelPayment'));

        self::assertSame(
            Response::HTTP_CREATED,
            $this->holdSlot($token, $locker->getId(), $this->future(1, 11), $this->future(1, 13))->getStatusCode(),
        );
    }

    public function testTheStatusCannotBeWrittenDirectly(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $a = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray();

        $patch = $this->authedRequest('PATCH', '/api/reservations/'.$a['reservationId'], $token, ['status' => 'confirmed'], 'application/merge-patch+json');

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $patch->getStatusCode());
    }

    public function testCannotCancelAnActiveReservation(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $a = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray();

        // Force the reservation into ACTIVE, which is not a cancellable state.
        $this->em->clear();
        $reservation = $this->em->find(Reservation::class, $a['reservationId']);
        $reservation->confirmPayment();
        $reservation->start();
        $this->em->flush();

        self::assertSame(Response::HTTP_CONFLICT, $this->cancel($token, $a['reservationId'])->getStatusCode());
        self::assertSame([], $this->gateway->callsTo('refund'));
    }

    public function testAnotherCustomersReservationCannotBeCancelled(): void
    {
        $locker = $this->createLocker();
        $a = $this->holdSlot($this->tokenFor($this->createCustomer()), $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray();

        $response = $this->cancel($this->tokenFor($this->createCustomer('bob@test.com')), $a['reservationId']);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }
}
