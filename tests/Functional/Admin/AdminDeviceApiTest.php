<?php

namespace App\Tests\Functional\Admin;

use App\Device\Domain\Enum\LockerEventType;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Entity\LockerEvent;
use App\Tests\Double\Device\InMemoryLockerGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locker devices and door wiring in the admin API (#70).
 */
final class AdminDeviceApiTest extends AbstractAdminApiTestCase
{
    public function testOperatorOnlySeesTheDevicesOfItsCompany(): void
    {
        $deviceA = $this->wireLocker($this->lockerA, 'board-a');
        $deviceB = $this->wireLocker($this->lockerB, 'board-b');

        $list = $this->as($this->operatorA, 'GET', '/api/admin/locker-devices');
        self::assertSame(Response::HTTP_OK, $list->getStatusCode());
        self::assertSame([$deviceA->getId()], self::ids($list));

        $detail = $this->as($this->operatorA, 'GET', '/api/admin/locker-devices/'.$deviceA->getId())->toArray();
        self::assertSame(['@context', '@id', '@type', 'id', 'identifier', 'lockerBay', 'channelCount', 'online', 'lastSeenAt', 'hasCredentials', 'credentialsIssuedAt', 'revokedAt', 'doors', 'secret', 'createdAt'], array_keys($detail));
        self::assertSame('board-a', $detail['identifier']);
        self::assertTrue($detail['hasCredentials']);
        // Never readable after it was issued (#71).
        self::assertNull($detail['secret']);
        self::assertSame($this->lockerA->getLockerBay()->getId(), $detail['lockerBay']['id']);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/locker-devices/'.$deviceB->getId())->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'GET', '/api/admin/locker-devices')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/locker-devices')->getStatusCode());

        self::assertCount(2, self::ids($this->as($this->admin, 'GET', '/api/admin/locker-devices')));
        self::assertSame([$deviceB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/locker-devices?q=RD-B')));
        self::assertSame(
            [$deviceA->getId()],
            self::ids($this->as($this->admin, 'GET', '/api/admin/locker-devices?lockerBayId='.$this->lockerA->getLockerBay()->getId())),
        );
    }

    public function testOnlyAdminsRegisterDevices(): void
    {
        $payload = ['identifier' => 'board-new', 'lockerBayId' => $this->lockerA->getLockerBay()->getId()];

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/locker-devices', $payload)->getStatusCode());

        $created = $this->as($this->admin, 'POST', '/api/admin/locker-devices', $payload);
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertSame('board-new', $created->toArray()['identifier']);
        self::assertNull($created->toArray()['lastSeenAt']);
        // The secret is returned once, stored hashed (#71).
        $secret = $created->toArray()['secret'];
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $secret);
        self::assertTrue($created->toArray()['hasCredentials']);
        $this->em->clear();
        $device = $this->em->getRepository(LockerDevice::class)->findOneBy(['identifier' => 'board-new']);
        self::assertTrue($device->verifySecret($secret));
        self::assertNull($this->as($this->admin, 'GET', '/api/admin/locker-devices/'.$device->getId())->toArray()['secret']);

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', '/api/admin/locker-devices', $payload)->getStatusCode());
        self::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $this->as($this->admin, 'POST', '/api/admin/locker-devices', ['lockerBayId' => 999999, 'identifier' => 'board-x'])->getStatusCode(),
        );

        $invalid = $this->as($this->admin, 'POST', '/api/admin/locker-devices', ['identifier' => 'bad id', 'lockerBayId' => 0]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $invalid->getStatusCode());
        $paths = array_column($invalid->toArray(false)['violations'], 'propertyPath');
        sort($paths);
        self::assertSame(['identifier', 'lockerBayId'], $paths);

        self::assertSame(
            Response::HTTP_BAD_REQUEST,
            $this->as($this->admin, 'POST', '/api/admin/locker-devices', $payload + ['lastSeenAt' => '2026-01-01'])->getStatusCode(),
        );
    }

    public function testAdminWiresAndUnwiresALockerDoor(): void
    {
        $device = $this->device('board-a', $this->lockerA);
        $url = '/api/admin/lockers/'.$this->lockerA->getId().'/door';

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PUT', $url, ['deviceId' => $device->getId(), 'channel' => 1])->getStatusCode());

        $wired = $this->as($this->admin, 'PUT', $url, ['deviceId' => $device->getId(), 'channel' => 2]);
        self::assertSame(Response::HTTP_OK, $wired->getStatusCode());
        self::assertSame(
            ['id' => $this->lockerA->getId(), 'deviceId' => $device->getId(), 'deviceIdentifier' => 'board-a', 'channel' => 2],
            array_diff_key($wired->toArray(), array_flip(['@context', '@id', '@type'])),
        );

        // Operators read the door, from the door and from the locker.
        self::assertSame(2, $this->as($this->operatorA, 'GET', $url)->toArray()['channel']);
        self::assertSame(
            ['deviceId' => $device->getId(), 'deviceIdentifier' => 'board-a', 'channel' => 2],
            array_diff_key($this->as($this->operatorA, 'GET', '/api/admin/lockers/'.$this->lockerA->getId())->toArray()['door'], array_flip(['@id', '@type'])),
        );
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'GET', $url)->getStatusCode());

        $unwired = $this->as($this->admin, 'PUT', $url, ['deviceId' => null, 'channel' => null]);
        self::assertSame(Response::HTTP_OK, $unwired->getStatusCode());
        self::assertNull($unwired->toArray()['deviceId']);
        $this->em->clear();
        self::assertFalse($this->em->find(Locker::class, $this->lockerA->getId())->isWired());
    }

    public function testADoorIsWiredOnceOnADeviceOfTheSameBay(): void
    {
        $device = $this->device('board-a', $this->lockerA);
        $otherBayDevice = $this->device('board-b', $this->lockerB);
        $neighbour = $this->createLocker();
        $neighbour->setLockerBay($this->lockerA->getLockerBay());
        $this->em->flush();
        $this->wireLocker($neighbour, 'board-a', 1);

        $url = '/api/admin/lockers/'.$this->lockerA->getId().'/door';

        $taken = $this->as($this->admin, 'PUT', $url, ['deviceId' => $device->getId(), 'channel' => 1]);
        self::assertSame(Response::HTTP_CONFLICT, $taken->getStatusCode());
        self::assertStringContainsString('Channel 1 of device "board-a"', $taken->toArray(false)['detail']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', $url, ['deviceId' => $otherBayDevice->getId(), 'channel' => 3])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', $url, ['deviceId' => 999999, 'channel' => 3])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', $url, ['deviceId' => $device->getId()])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', $url, ['deviceId' => $device->getId(), 'channel' => 0])->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'PUT', '/api/admin/lockers/999999/door', ['deviceId' => $device->getId(), 'channel' => 3])->getStatusCode());

        // Re-wiring a locker to its own door is not a conflict.
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'PUT', '/api/admin/lockers/'.$neighbour->getId().'/door', ['deviceId' => $device->getId(), 'channel' => 1])->getStatusCode());
    }

    public function testOnlyAdminsRotateAndRevokeTheSecretOfADevice(): void
    {
        $device = $this->wireLocker($this->lockerA, 'board-a');
        $rotate = '/api/admin/locker-devices/'.$device->getId().'/rotate-secret';
        $revoke = '/api/admin/locker-devices/'.$device->getId().'/revoke';
        $gateway = static::getContainer()->get(InMemoryLockerGateway::class);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', $rotate)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', $revoke)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'POST', '/api/admin/locker-devices/999999/revoke')->getStatusCode());

        $revoked = $this->as($this->admin, 'POST', $revoke);
        self::assertSame(Response::HTTP_OK, $revoked->getStatusCode());
        self::assertFalse($revoked->toArray()['hasCredentials']);
        self::assertNotNull($revoked->toArray()['revokedAt']);
        self::assertNull($revoked->toArray()['secret']);

        $rotated = $this->as($this->admin, 'POST', $rotate);
        self::assertSame(Response::HTTP_OK, $rotated->getStatusCode());
        self::assertTrue($rotated->toArray()['hasCredentials']);
        self::assertNull($rotated->toArray()['revokedAt']);
        $secret = $rotated->toArray()['secret'];

        $this->em->clear();
        $device = $this->em->find(LockerDevice::class, $device->getId());
        self::assertTrue($device->verifySecret($secret));
        self::assertFalse($device->verifySecret('board-a-fixture-secret'));
        self::assertSame([['board-a', 'credentials_revoked'], ['board-a', 'secret_rotated']], $gateway->disconnected);
    }

    public function testAlertsAreListedAmongTheLockerEvents(): void
    {
        $ids = [];
        foreach ([LockerEventType::DOOR_OPENED, LockerEventType::ALERT_DOOR_FORCED, LockerEventType::DEVICE_OFFLINE, LockerEventType::ALERT_DOOR_LEFT_OPEN] as $type) {
            $event = (new LockerEvent())->setLocker($this->lockerA)->setType($type)->setPayload([]);
            $this->em->persist($event);
            $this->em->flush();
            $ids[$type->value] = $event->getId();
        }

        self::assertSame(
            [$ids['alert_door_left_open'], $ids['alert_door_forced']],
            self::ids($this->as($this->operatorA, 'GET', '/api/admin/locker-events?alerts=true')),
        );
        self::assertSame([$ids['device_offline']], self::ids($this->as($this->operatorA, 'GET', '/api/admin/locker-events?type=device_offline')));
        self::assertSame([], self::ids($this->as($this->operatorB, 'GET', '/api/admin/locker-events?alerts=true')));
    }

    private function device(string $identifier, Locker $inBayOf): LockerDevice
    {
        $device = new LockerDevice($identifier, $inBayOf->getLockerBay());
        $this->em->persist($device);
        $this->em->flush();

        return $device;
    }
}
