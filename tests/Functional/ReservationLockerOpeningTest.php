<?php

namespace App\Tests\Functional;

use App\Device\Domain\Enum\LockerActionType;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Tests\Double\Device\InMemoryLockerGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * POST /api/reservations/{id}/open (#58), driven by the in-memory locker
 * gateway (see config/services.yaml, when@test).
 */
final class ReservationLockerOpeningTest extends AbstractApiTestCase
{
    use ReservationFactory;

    private InMemoryLockerGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = static::getContainer()->get(InMemoryLockerGateway::class);
    }

    public function testOpensTheLockerStartsTheReservationAndRecordsTheAction(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $reservation = $this->createReservation($customer, $locker);

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);
        self::assertSame([
            'reservationId' => $reservation->getId(),
            'locker' => $locker->getId(),
            'status' => 'opened',
            'reservationStatus' => 'active',
        ], $response->toArray());
        self::assertCount(1, $this->gateway->openedLockers);
        self::assertSame($locker->getId(), $this->gateway->openedLockers[0]->getId());

        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::SUCCESS, $action->getStatus());
        self::assertSame(LockerActionType::OPEN, $action->getType());
        self::assertSame($customer->getId(), $action->getRequestedByCustomer()?->getId());
        self::assertSame($reservation->getId(), $action->getReservation()?->getId());
        self::assertSame($locker->getId(), $action->getLocker()?->getId());
        self::assertNotNull($action->getProcessedAt());

        self::assertSame(ReservationStatus::ACTIVE, $this->em->find(Reservation::class, $reservation->getId())->getStatus());
        self::assertSame(LockerStatus::OCCUPIED, $this->em->find(Locker::class, $locker->getId())->getStatus());
    }

    public function testAnActiveReservationReopensDuringOvertime(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::ALREADY_OPEN);
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker(), 'active', '-3 hours', '-1 hour');

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('already_open', $response->toArray()['status']);
        self::assertSame('active', $response->toArray()['reservationStatus']);
        self::assertSame(LockerActionStatus::SUCCESS, $this->singleAction()->getStatus());
    }

    public function testOpensFromFifteenMinutesBeforeTheStart(): void
    {
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker(), 'confirmed', '+10 minutes', '+2 hours');

        self::assertSame(Response::HTTP_OK, $this->open($reservation, $this->tokenFor($customer))->getStatusCode());
    }

    public function testTheReservationOfAnotherCustomerIsNotFoundAndTheAttemptIsRecorded(): void
    {
        $owner = $this->createCustomer('owner@test.com');
        $intruder = $this->createCustomer('intruder@test.com');
        $reservation = $this->createReservation($owner, $this->createLocker());

        $response = $this->open($reservation, $this->tokenFor($intruder));

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::REFUSED, $action->getStatus());
        self::assertSame($intruder->getId(), $action->getRequestedByCustomer()?->getId());
        self::assertSame($reservation->getId(), $action->getReservation()?->getId());
        self::assertSame(ReservationStatus::CONFIRMED, $this->em->find(Reservation::class, $reservation->getId())->getStatus());
    }

    public function testAnUnknownReservationIsNotFound(): void
    {
        $token = $this->tokenFor($this->createCustomer());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->request('POST', '/api/reservations/999999/open', $token)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->request('POST', '/api/reservations/abc/open', $token)->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame(0, $this->em->getRepository(LockerAction::class)->count([]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedStates(): iterable
    {
        yield 'unpaid (pending)' => ['pending'];
        yield 'confirmed without a payment' => ['confirmed_without_payment'];
        yield 'cancelled' => ['cancelled'];
        yield 'completed' => ['completed'];
        yield 'expired' => ['expired'];
    }

    #[DataProvider('refusedStates')]
    public function testAReservationThatGivesNoAccessIsForbidden(string $state): void
    {
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker(), $state);

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringStartsWith('application/problem+json', $response->getHeaders(false)['content-type'][0]);
        self::assertSame([], $this->gateway->openedLockers);
        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::REFUSED, $action->getStatus());
        self::assertSame($response->toArray(false)['detail'], $action->getErrorMessage());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function outsideTheWindow(): iterable
    {
        yield 'too early' => ['confirmed', '+20 minutes', '+2 hours'];
        yield 'confirmed and ended' => ['confirmed', '-3 hours', '-1 minute'];
    }

    #[DataProvider('outsideTheWindow')]
    public function testOutsideTheOpeningWindowIsAConflict(string $state, string $startsAt, string $endsAt): void
    {
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker(), $state, $startsAt, $endsAt);

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame(LockerActionStatus::REFUSED, $this->singleAction()->getStatus());
        self::assertSame(ReservationStatus::CONFIRMED, $this->em->find(Reservation::class, $reservation->getId())->getStatus());
    }

    public function testALockerStillInUseByAPreviousReservationIsAConflict(): void
    {
        $locker = $this->createLocker();
        $this->createReservation($this->createCustomer('previous@test.com'), $locker, 'active', '-3 hours', '-10 minutes');
        $customer = $this->createCustomer('next@test.com');
        $reservation = $this->createReservation($customer, $locker, 'confirmed', '-5 minutes', '+2 hours');

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
    }

    public function testAnonymousCallersAreRejected(): void
    {
        $reservation = $this->createReservation($this->createCustomer(), $this->createLocker());

        $response = $this->client->request('POST', '/api/reservations/'.$reservation->getId().'/open');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame(0, $this->em->getRepository(LockerAction::class)->count([]));
    }

    public function testADeviceTimeoutAnswers504AndKeepsTheReservationConfirmed(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::TIMEOUT, 'timeout');
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker());

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_GATEWAY_TIMEOUT, $response->getStatusCode());
        self::assertStringStartsWith('application/problem+json', $response->getHeaders(false)['content-type'][0]);
        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::FAILED, $action->getStatus());
        self::assertSame('timeout', $action->getErrorMessage());
        self::assertSame(ReservationStatus::CONFIRMED, $this->em->find(Reservation::class, $reservation->getId())->getStatus());
    }

    public function testADeviceFailureAnswers502(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::FAILED, 'jammed');
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker());

        $response = $this->open($reservation, $this->tokenFor($customer));

        self::assertSame(Response::HTTP_BAD_GATEWAY, $response->getStatusCode());
        self::assertSame('jammed', $this->singleAction()->getErrorMessage());
    }

    public function testOnlyPostIsExposed(): void
    {
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker());

        $response = $this->request('GET', '/api/reservations/'.$reservation->getId().'/open', $this->tokenFor($customer));

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
    }

    public function testAttemptsAreThrottledPerCustomer(): void
    {
        $token = $this->tokenFor($this->createCustomer());

        // Refused attempts count too: 10 per minute.
        for ($i = 1; $i <= 10; ++$i) {
            self::assertSame(Response::HTTP_NOT_FOUND, $this->request('POST', '/api/reservations/999999/open', $token)->getStatusCode());
        }
        $response = $this->request('POST', '/api/reservations/999999/open', $token);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertGreaterThan(0, (int) $response->getHeaders(false)['retry-after'][0]);
    }

    public function testCommandsAreThrottledPerLockerButNotByOtherCustomersRefusals(): void
    {
        $owner = $this->createCustomer('owner@test.com');
        $reservation = $this->createReservation($owner, $this->createLocker());
        $intruderToken = $this->tokenFor($this->createCustomer('intruder@test.com'));
        $ownerToken = $this->tokenFor($owner);

        // Someone else's refused attempts never reach the device: they do not use the locker's quota.
        for ($i = 1; $i <= 5; ++$i) {
            self::assertSame(Response::HTTP_NOT_FOUND, $this->open($reservation, $intruderToken)->getStatusCode());
        }

        // 5 commands per minute and per locker.
        for ($i = 1; $i <= 5; ++$i) {
            self::assertSame(Response::HTTP_OK, $this->open($reservation, $ownerToken)->getStatusCode());
        }
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->open($reservation, $ownerToken)->getStatusCode());
        self::assertCount(5, $this->gateway->openedLockers);
    }

    private function open(Reservation $reservation, string $token): ResponseInterface
    {
        return $this->request('POST', '/api/reservations/'.$reservation->getId().'/open', $token);
    }

    /**
     * Same Accept header as the mobile app; no body.
     */
    private function request(string $method, string $url, string $token): ResponseInterface
    {
        return $this->client->request($method, $url, [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
        ]);
    }

    private function singleAction(): LockerAction
    {
        $this->em->clear();
        $actions = $this->em->getRepository(LockerAction::class)->findAll();
        self::assertCount(1, $actions);

        return $actions[0];
    }
}
