<?php

namespace App\Tests\Functional;

use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Tests\Double\Device\InMemoryLockerGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/locker/{id}/open, driven by the in-memory locker gateway
 * (see config/services.yaml, when@test).
 */
final class LockerOpeningTest extends AbstractApiTestCase
{
    private InMemoryLockerGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = static::getContainer()->get(InMemoryLockerGateway::class);
    }

    public function testOpensTheLockerAndRecordsTheAction(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();

        $response = $this->openRequest('GET', '/api/locker/'.$locker->getId().'/open', $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);
        self::assertSame(['locker' => $locker->getId(), 'status' => 'opened'], $response->toArray());
        self::assertCount(1, $this->gateway->openedLockers);
        self::assertSame($locker->getId(), $this->gateway->openedLockers[0]->getId());

        $action = $this->singleAction();
        self::assertSame($locker->getId(), $action->getLocker()->getId());
        self::assertSame('open', $action->getType());
        self::assertSame(LockerActionStatus::SUCCESS, $action->getStatus());
        self::assertSame($customer->getId(), $action->getRequestedByCustomer()?->getId());
        self::assertNotNull($action->getProcessedAt());
        self::assertNull($action->getErrorMessage());
    }

    public function testAnAlreadyOpenDoorAnswers200(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::ALREADY_OPEN);
        $locker = $this->createLocker();

        $response = $this->openRequest('GET', '/api/locker/'.$locker->getId().'/open', $this->tokenFor($this->createCustomer()));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(['locker' => $locker->getId(), 'status' => 'already_open'], $response->toArray());
        self::assertSame(LockerActionStatus::SUCCESS, $this->singleAction()->getStatus());
    }

    public function testAnyAcceptHeaderGetsPlainJson(): void
    {
        $locker = $this->createLocker();

        $response = $this->client->request('GET', '/api/locker/'.$locker->getId().'/open', [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($this->createCustomer()), 'Accept' => '*/*'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);
        self::assertSame(['locker' => $locker->getId(), 'status' => 'opened'], $response->toArray());
    }

    public function testJsonLdIsAvailableOnRequest(): void
    {
        $locker = $this->createLocker();

        $response = $this->client->request('GET', '/api/locker/'.$locker->getId().'/open', [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($this->createCustomer()), 'Accept' => 'application/ld+json'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('LockerOpening', $body['@type']);
        self::assertSame('/api/locker/'.$locker->getId().'/open', $body['@id']);
        self::assertSame('opened', $body['status']);
    }

    public function testADeviceTimeoutAnswers504(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::TIMEOUT, 'timeout');
        $locker = $this->createLocker();

        $response = $this->openRequest('GET', '/api/locker/'.$locker->getId().'/open', $this->tokenFor($this->createCustomer()));

        self::assertSame(Response::HTTP_GATEWAY_TIMEOUT, $response->getStatusCode());
        self::assertStringStartsWith('application/problem+json', $response->getHeaders(false)['content-type'][0]);
        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::FAILED, $action->getStatus());
        self::assertSame('timeout', $action->getErrorMessage());
    }

    public function testADeviceFailureAnswers500(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::FAILED, 'jammed');
        $locker = $this->createLocker();

        $response = $this->openRequest('GET', '/api/locker/'.$locker->getId().'/open', $this->tokenFor($this->createCustomer()));

        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::FAILED, $action->getStatus());
        self::assertSame('jammed', $action->getErrorMessage());
    }

    public function testAnUnknownLockerAnswers404WithoutContactingTheDevice(): void
    {
        $token = $this->tokenFor($this->createCustomer());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->openRequest('GET', '/api/locker/999999/open', $token)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->openRequest('GET', '/api/locker/abc/open', $token)->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame(0, $this->em->getRepository(LockerAction::class)->count([]));
    }

    public function testAnonymousCallersAreRejected(): void
    {
        $locker = $this->createLocker();

        $response = $this->client->request('GET', '/api/locker/'.$locker->getId().'/open');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
    }

    public function testOnlyGetIsExposed(): void
    {
        $locker = $this->createLocker();

        $response = $this->openRequest('POST', '/api/locker/'.$locker->getId().'/open', $this->tokenFor($this->createCustomer()));

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
    }

    /**
     * #56: the action and event journals can no longer be read or forged through the API.
     */
    public function testLockerActionsAndEventsAreNotApiResources(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $action = (new LockerAction())->setLocker($locker)->setType('open');
        $event = (new LockerEvent())->setLocker($locker)->setType('door_opened');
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
        $this->em->persist((new LockerAction())->setLocker($locker)->setType('open')->setRequestedByCustomer($customer));
        $this->em->persist((new LockerEvent())->setLocker($locker)->setType('door_opened'));
        $this->em->flush();

        $response = $this->openRequest('GET', '/api/lockers/'.$locker->getId(), $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertArrayNotHasKey('actions', $response->toArray());
        self::assertArrayNotHasKey('events', $response->toArray());
    }

    private function singleAction(): LockerAction
    {
        $this->em->clear();
        $actions = $this->em->getRepository(LockerAction::class)->findAll();
        self::assertCount(1, $actions);

        return $actions[0];
    }
}
