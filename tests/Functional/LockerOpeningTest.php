<?php

namespace App\Tests\Functional;

use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Enum\LockerEventType;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Tests\Double\Device\InMemoryLockerGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locker journal and the removed unchecked opening route (#56, #58). The
 * opening itself is covered by ReservationLockerOpeningTest.
 */
final class LockerOpeningTest extends AbstractApiTestCase
{
    use ReservationFactory;

    private InMemoryLockerGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = static::getContainer()->get(InMemoryLockerGateway::class);
    }

    /**
     * #58: the opening by locker id, with no reservation check, is gone.
     */
    public function testTheOpeningByLockerIdNoLongerExists(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $this->createReservation($customer, $locker);
        $token = $this->tokenFor($customer);

        foreach (['GET', 'POST'] as $method) {
            $response = $this->openRequest($method, '/api/locker/'.$locker->getId().'/open', $token);
            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode(), $method);
        }
        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame(0, $this->em->getRepository(LockerAction::class)->count([]));
    }

    /**
     * #56: the action and event journals can no longer be read or forged through the API.
     */
    public function testLockerActionsAndEventsAreNotApiResources(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $action = (new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN);
        $event = (new LockerEvent())->setLocker($locker)->setType(LockerEventType::DOOR_OPENED);
        $this->em->persist($action);
        $this->em->persist($event);
        $this->em->flush();

        $token = $this->tokenFor($customer);
        $requests = [
            ['GET', '/api/locker_actions'],
            ['POST', '/api/locker_actions'],
            ['GET', '/api/locker_actions/'.$action->getId()],
            ['PATCH', '/api/locker_actions/'.$action->getId()],
            ['DELETE', '/api/locker_actions/'.$action->getId()],
            ['GET', '/api/locker_events'],
            ['POST', '/api/locker_events'],
            ['GET', '/api/locker_events/'.$event->getId()],
            ['PATCH', '/api/locker_events/'.$event->getId()],
            ['DELETE', '/api/locker_events/'.$event->getId()],
        ];

        foreach ($requests as [$method, $url]) {
            $status = $this->authedRequest($method, $url, $token, ['type' => 'forged'])->getStatusCode();
            self::assertContains($status, [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], $method.' '.$url);
        }

        $this->em->clear();
        self::assertSame(1, $this->em->getRepository(LockerAction::class)->count([]));
        self::assertSame(1, $this->em->getRepository(LockerEvent::class)->count([]));
    }

    /**
     * Same Accept header as the mobile app.
     */
    private function openRequest(string $method, string $url, string $token): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request($method, $url, [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
        ]);
    }

    public function testTheLockerResourceDoesNotEmbedItsJournal(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $this->em->persist((new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN)->setRequestedByCustomer($customer));
        $this->em->persist((new LockerEvent())->setLocker($locker)->setType(LockerEventType::DOOR_OPENED));
        $this->em->flush();

        $response = $this->openRequest('GET', '/api/lockers/'.$locker->getId(), $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertArrayNotHasKey('actions', $response->toArray());
        self::assertArrayNotHasKey('events', $response->toArray());
    }
}
