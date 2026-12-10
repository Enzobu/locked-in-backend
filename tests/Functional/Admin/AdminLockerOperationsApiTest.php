<?php

namespace App\Tests\Functional\Admin;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Infrastructure\WebSocket\Server\DoctrineDeviceActivityRecorder;
use App\Tests\Double\Device\InMemoryLockerGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locker operations in the admin API (#89): remote opening, live status,
 * board configuration, pagination.
 */
final class AdminLockerOperationsApiTest extends AbstractAdminApiTestCase
{
    private InMemoryLockerGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = static::getContainer()->get(InMemoryLockerGateway::class);
    }

    // --- Remote opening ---------------------------------------------------

    public function testAnOperatorOpensALockerOfItsCompanyWithAReason(): void
    {
        $this->wireLocker($this->lockerA, 'board-a', 3);

        $response = $this->as($this->operatorA, 'POST', $this->openUrl($this->lockerA), ['reason' => '  Customer stuck, called the support ']);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $action = $response->toArray();
        self::assertSame('open', $action['type']);
        self::assertSame('success', $action['status']);
        self::assertSame('Customer stuck, called the support', $action['reason']);
        self::assertSame($this->lockerA->getId(), $action['locker']['id']);
        self::assertNull($action['reservationId']);
        self::assertSame(
            ['type' => 'back_office', 'id' => $this->operatorA->getId(), 'email' => 'operator-a@test.com'],
            array_intersect_key($action['requestedBy'], array_flip(['type', 'id', 'email'])),
        );
        self::assertSame([$this->lockerA->getId()], array_map(static fn (Locker $l) => $l->getId(), $this->gateway->openedLockers));

        // Listed among the remote openings of the locker.
        self::assertSame([$action['id']], self::ids($this->as($this->operatorA, 'GET', '/api/admin/locker-actions?remote=true&lockerId='.$this->lockerA->getId())));
    }

    public function testAnOutOfOrderLockerIsOpenedForMaintenance(): void
    {
        $this->wireLocker($this->lockerB, 'board-b');

        $response = $this->as($this->admin, 'POST', $this->openUrl($this->lockerB), ['reason' => 'Maintenance of the lock']);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertSame(LockerStatus::OUT_OF_ORDER, $this->em->find(Locker::class, $this->lockerB->getId())->getStatus());
    }

    public function testTheReasonIsMandatory(): void
    {
        $this->wireLocker($this->lockerA, 'board-a');

        foreach ([[], ['reason' => ''], ['reason' => '  a '], ['reason' => str_repeat('x', 501)]] as $body) {
            $response = $this->as($this->operatorA, 'POST', $this->openUrl($this->lockerA), $body);
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), json_encode($body));
            self::assertSame('reason', $response->toArray(false)['violations'][0]['propertyPath']);
        }
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->operatorA, 'POST', $this->openUrl($this->lockerA), ['reason' => 'Valid reason', 'force' => true])->getStatusCode());

        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame(0, $this->em->getRepository(LockerAction::class)->count([]));
    }

    public function testALockerOfAnotherCompanyIsNotFound(): void
    {
        $this->wireLocker($this->lockerB, 'board-b');

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'POST', $this->openUrl($this->lockerB), ['reason' => 'Curious operator'])->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'POST', '/api/admin/lockers/999999/open', ['reason' => 'Unknown locker'])->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'POST', $this->openUrl($this->lockerA), ['reason' => 'Anonymous'])->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'POST', $this->openUrl($this->lockerA))->getStatusCode());
        self::assertSame([], $this->gateway->openedLockers);
    }

    public function testAFailedOpeningIsRecordedAndReported(): void
    {
        $this->wireLocker($this->lockerA, 'board-a');

        $this->gateway->willAnswer(LockerCommandOutcome::TIMEOUT, 'device_offline');
        $timeout = $this->as($this->operatorA, 'POST', $this->openUrl($this->lockerA), ['reason' => 'Customer stuck']);
        self::assertSame(Response::HTTP_GATEWAY_TIMEOUT, $timeout->getStatusCode());
        self::assertStringContainsString('device_offline, locker action', $timeout->toArray(false)['detail']);

        $this->gateway->willAnswer(LockerCommandOutcome::FAILED, 'jammed');
        self::assertSame(Response::HTTP_BAD_GATEWAY, $this->as($this->operatorA, 'POST', $this->openUrl($this->lockerA), ['reason' => 'Customer stuck'])->getStatusCode());

        $this->em->clear();
        $actions = $this->em->getRepository(LockerAction::class)->findBy([], ['id' => 'ASC']);
        self::assertSame([LockerActionStatus::FAILED, LockerActionStatus::FAILED], array_map(static fn (LockerAction $a) => $a->getStatus(), $actions));
        self::assertSame(['device_offline', 'jammed'], array_map(static fn (LockerAction $a) => $a->getErrorMessage(), $actions));
        self::assertSame($this->operatorA->getId(), $actions[0]->getRequestedByUser()?->getId());
    }

    // --- Live status --------------------------------------------------------

    public function testTheLockerShowsTheLiveStatusOfItsDoorAndBoard(): void
    {
        $device = $this->wireLocker($this->lockerA, 'board-a', 2);

        $before = $this->as($this->operatorA, 'GET', '/api/admin/lockers/'.$this->lockerA->getId())->toArray();
        self::assertFalse($before['online']);
        self::assertSame('unknown', $before['doorState']);
        self::assertNull($before['doorStateChangedAt']);
        self::assertSame(
            ['id' => $this->lockerA->getSpecification()->getId(), 'name' => $this->lockerA->getSpecification()->getName(), 'width' => 35, 'height' => 30, 'depth' => 45, 'material' => 'Steel', 'rechargeable' => false],
            array_diff_key($before['specification'], ['@id' => true, '@type' => true]),
        );

        // What the WebSocket server records when the board talks (#72, #89).
        $recorder = static::getContainer()->get(DoctrineDeviceActivityRecorder::class);
        $now = new \DateTimeImmutable();
        $recorder->deviceSeen('board-a', $now);
        $recorder->doorState('board-a', 2, true, $now);

        $after = $this->as($this->operatorA, 'GET', '/api/admin/lockers/'.$this->lockerA->getId())->toArray();
        self::assertTrue($after['online']);
        self::assertSame('open', $after['doorState']);
        self::assertSame($now->format(\DATE_ATOM), $after['doorStateChangedAt']);
        self::assertSame($now->format(\DATE_ATOM), $after['lastSeenAt']);
        self::assertSame([$this->lockerA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/lockers?doorState=open')));
        self::assertSame([], self::ids($this->as($this->operatorA, 'GET', '/api/admin/lockers?doorState=closed')));

        $bay = $this->as($this->operatorA, 'GET', '/api/admin/locker-bays/'.$this->lockerA->getLockerBay()->getId())->toArray();
        self::assertSame(1, $bay['lockers']['openDoors']);
        self::assertSame(['total' => 1, 'online' => 1, 'lastSeenAt' => $now->format(\DATE_ATOM)], array_diff_key($bay['devices'], ['@id' => true, '@type' => true]));

        $board = $this->as($this->operatorA, 'GET', '/api/admin/locker-devices/'.$device->getId())->toArray();
        self::assertTrue($board['online']);
        self::assertCount(8, $board['doors']);
        self::assertSame(
            ['channel' => 2, 'lockerId' => $this->lockerA->getId(), 'lockerNumber' => $this->lockerA->getNumber(), 'doorState' => 'open', 'doorStateChangedAt' => $now->format(\DATE_ATOM)],
            array_diff_key($board['doors'][1], ['@id' => true, '@type' => true]),
        );
        self::assertNull($board['doors'][0]['lockerId']);

        // A board silent for too long is offline (LOCKER_DEVICE_OFFLINE_AFTER = 180 s).
        $this->em->clear();
        $stale = $this->em->find(LockerDevice::class, $device->getId());
        (new \ReflectionProperty(LockerDevice::class, 'lastSeenAt'))->setValue($stale, $now->modify('-181 seconds'));
        $this->em->flush();
        self::assertFalse($this->as($this->operatorA, 'GET', '/api/admin/lockers/'.$this->lockerA->getId())->toArray()['online']);
        self::assertSame(0, $this->as($this->operatorA, 'GET', '/api/admin/locker-bays/'.$this->lockerA->getLockerBay()->getId())->toArray()['devices']['online']);
    }

    // --- Board configuration ------------------------------------------------

    public function testAnAdminRegistersAndConfiguresABoard(): void
    {
        $bayA = $this->lockerA->getLockerBay()->getId();
        $created = $this->as($this->admin, 'POST', '/api/admin/locker-devices', ['identifier' => 'board-12', 'lockerBayId' => $bayA, 'channelCount' => 12]);
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertSame(12, $created->toArray()['channelCount']);
        self::assertCount(12, $created->toArray()['doors']);
        $url = '/api/admin/locker-devices/'.$created->toArray()['id'];

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'POST', '/api/admin/locker-devices', ['identifier' => 'board-65', 'lockerBayId' => $bayA, 'channelCount' => 65])->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', $url, ['channelCount' => 4])->getStatusCode());

        $this->as($this->admin, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/door', ['deviceId' => $created->toArray()['id'], 'channel' => 10]);
        $tooFew = $this->as($this->admin, 'PATCH', $url, ['channelCount' => 8]);
        self::assertSame(Response::HTTP_CONFLICT, $tooFew->getStatusCode());
        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'PATCH', $url, ['lockerBayId' => $this->lockerB->getLockerBay()->getId()])->getStatusCode());
        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'DELETE', $url)->getStatusCode());
        // A channel beyond the doors of the board is refused.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/door', ['deviceId' => $created->toArray()['id'], 'channel' => 13])->getStatusCode());

        $this->as($this->admin, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/door', ['deviceId' => null, 'channel' => null]);
        $moved = $this->as($this->admin, 'PATCH', $url, ['channelCount' => 4, 'lockerBayId' => $this->lockerB->getLockerBay()->getId()]);
        self::assertSame(Response::HTTP_OK, $moved->getStatusCode());
        self::assertSame(4, $moved->toArray()['channelCount']);
        self::assertSame($this->lockerB->getLockerBay()->getId(), $moved->toArray()['lockerBay']['id']);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PATCH', $url, ['lockerBayId' => 999999])->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'PATCH', $url, ['identifier' => 'renamed'])->getStatusCode());

        // Now in company B: out of operator A's scope.
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', $url)->getStatusCode());

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorB, 'DELETE', $url)->getStatusCode());
        self::assertSame(Response::HTTP_NO_CONTENT, $this->as($this->admin, 'DELETE', $url)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'GET', $url)->getStatusCode());
        self::assertSame([['board-12', 'device_deleted']], $this->gateway->disconnected);
    }

    // --- Pagination ---------------------------------------------------------

    public function testListsArePaginatedWithAClientPageSize(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $locker = $this->createLocker();
            $locker->setLockerBay($this->lockerA->getLockerBay());
        }
        $this->em->flush();

        $page = $this->as($this->operatorA, 'GET', '/api/admin/lockers?itemsPerPage=2&page=2')->toArray();
        self::assertSame(4, $page['totalItems']);
        self::assertCount(2, $page['member']);
        self::assertStringContainsString('page=2', $page['view']['@id']);

        // At most 100 per page.
        self::assertCount(4, $this->as($this->operatorA, 'GET', '/api/admin/lockers?itemsPerPage=1000')->toArray()['member']);
        $specifications = $this->as($this->operatorA, 'GET', '/api/admin/specifications?itemsPerPage=1')->toArray();
        self::assertCount(1, $specifications['member']);
        self::assertGreaterThan(1, $specifications['totalItems']);
    }

    private function openUrl(Locker $locker): string
    {
        return '/api/admin/lockers/'.$locker->getId().'/open';
    }
}
