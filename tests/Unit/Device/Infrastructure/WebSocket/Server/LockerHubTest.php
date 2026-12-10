<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\CommandEnvelope;
use App\Device\Infrastructure\WebSocket\Server\LockerHub;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class LockerHubTest extends TestCase
{
    private MockClock $clock;
    private InMemoryResponseSink $responses;
    private InMemoryDeviceActivityRecorder $activity;
    private InMemoryDeviceAuthenticator $authenticator;
    private LockerHub $hub;

    protected function setUp(): void
    {
        $this->authenticator = new InMemoryDeviceAuthenticator();
        $this->authenticator->devices->add(WiredLockers::device('device-a'), WiredLockers::device('device-b'));
        $this->clock = new MockClock('2026-12-10 10:00:00');
        $this->responses = new InMemoryResponseSink();
        $this->activity = new InMemoryDeviceActivityRecorder();
        $this->hub = new LockerHub(
            $this->authenticator,
            $this->responses,
            $this->activity,
            $this->clock,
            new NullLogger(),
            pingInterval: 30,
            idleTimeout: 90,
            identifyTimeout: 10,
            seenThrottle: 60,
            pendingGrace: 30,
            doorOpenAlert: 300,
            commandedWindow: 30,
            offlineCheckInterval: 60,
        );
    }

    public function testIdentifyRegistersTheDeviceAndWelcomesIt(): void
    {
        $connection = $this->connect(1, 'device-a');

        self::assertSame(['device-a'], $this->hub->connectedDevices());
        self::assertSame(
            ['type' => 'welcome', 'deviceId' => 'device-a', 'protocol' => 1, 'serverTime' => $this->clock->now()->getTimestamp()],
            $connection->lastSent(),
        );
        self::assertSame('device-a', $this->activity->seen[0][0]);
        self::assertNull($connection->closedWith);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function rejectedIdentifications(): iterable
    {
        yield 'no secret' => [['deviceId' => 'device-a']];
        yield 'wrong secret' => [['deviceId' => 'device-a', 'secret' => WiredLockers::secret('device-b')]];
        yield 'secret not a string' => [['deviceId' => 'device-a', 'secret' => 42]];
        yield 'unknown device' => [['deviceId' => 'device-z', 'secret' => WiredLockers::secret('device-z')]];
        yield 'malformed device id' => [['deviceId' => 'bad id with spaces', 'secret' => WiredLockers::secret('device-a')]];
    }

    /**
     * @param array<string, mixed> $identify
     */
    #[DataProvider('rejectedIdentifications')]
    public function testAnIdentificationWithoutTheRightSecretIsRejected(array $identify): void
    {
        $connection = new FakeDeviceConnection(1);
        $this->hub->onOpen($connection);

        $this->hub->onMessage($connection, json_encode(['type' => 'identify'] + $identify, JSON_THROW_ON_ERROR));

        self::assertSame([], $this->hub->connectedDevices());
        self::assertSame(['type' => 'error', 'error' => 'identify_rejected'], $connection->lastSent());
        self::assertSame(LockerHub::CLOSE_POLICY_VIOLATION, $connection->closedWith[0]);
        self::assertSame([], $this->activity->seen);
    }

    public function testARevokedDeviceCannotIdentify(): void
    {
        $this->authenticator->devices->findOneByIdentifier('device-a')?->revokeCredentials($this->clock->now());
        $connection = new FakeDeviceConnection(1);
        $this->hub->onOpen($connection);

        $this->hub->onMessage($connection, json_encode(['type' => 'identify', 'deviceId' => 'device-a', 'secret' => WiredLockers::secret('device-a')], JSON_THROW_ON_ERROR));

        self::assertSame([], $this->hub->connectedDevices());
        self::assertSame(LockerHub::CLOSE_POLICY_VIOLATION, $connection->closedWith[0]);
    }

    public function testADeviceWhoseSecretChangedIsDisconnected(): void
    {
        $deviceA = $this->connect(1, 'device-a');
        $deviceB = $this->connect(2, 'device-b');

        $this->hub->disconnect('device-a', 'credentials_revoked');
        $this->hub->disconnect('device-z', 'credentials_revoked');

        self::assertSame(['device-b'], $this->hub->connectedDevices());
        self::assertSame(['type' => 'error', 'error' => 'credentials_revoked'], $deviceA->lastSent());
        self::assertSame([LockerHub::CLOSE_CREDENTIALS_CHANGED, 'credentials_revoked'], $deviceA->closedWith);
        self::assertNull($deviceB->closedWith);
        self::assertSame(1, $this->hub->connectionCount());
    }

    public function testMessagesBeforeIdentifyAreRefused(): void
    {
        $connection = new FakeDeviceConnection(1);
        $this->hub->onOpen($connection);

        $this->hub->onMessage($connection, '{"type":"command_result","status":"opened","correlationId":"c"}');

        self::assertSame(['type' => 'error', 'error' => 'not_identified'], $connection->lastSent());
    }

    public function testInvalidJsonGetsAnError(): void
    {
        $connection = $this->connect(1, 'device-a');

        $this->hub->onMessage($connection, '{"type":');
        self::assertSame(['type' => 'error', 'error' => 'invalid_message'], $connection->lastSent());

        $this->hub->onMessage($connection, '"just a string"');
        self::assertSame(['type' => 'error', 'error' => 'invalid_message'], $connection->lastSent());
    }

    public function testACommandIsSentToItsDeviceAndTheAnswerHandedBack(): void
    {
        $deviceA = $this->connect(1, 'device-a');
        $deviceB = $this->connect(2, 'device-b');

        $this->hub->dispatch($this->envelope('cid-1', 'device-a', lockerId: 7));

        self::assertSame(
            ['type' => 'command', 'action' => 'open', 'locker' => 7, 'correlationId' => 'cid-1'],
            $deviceA->lastSent(),
        );
        self::assertSame(['welcome'], $deviceB->sentTypes());
        self::assertSame(1, $this->hub->pendingCount());

        $this->hub->onMessage($deviceA, '{"type":"command_result","locker":7,"status":"opened","correlationId":"cid-1"}');

        self::assertSame(
            ['type' => 'command_result', 'locker' => 7, 'status' => 'opened', 'correlationId' => 'cid-1'],
            $this->responses->published['cid-1'],
        );
        self::assertSame(0, $this->hub->pendingCount());
        self::assertSame(['command_sent', 'command_result'], $this->activity->eventTypes());
        self::assertSame(7, $this->activity->events[1]['lockerId']);
        self::assertSame('opened', $this->activity->events[1]['payload']['status']);
        self::assertSame('device-a', $this->activity->events[1]['payload']['deviceId']);
    }

    public function testAFirmwareErrorFrameIsHandedBackAsTheAnswer(): void
    {
        $device = $this->connect(1, 'device-a');
        $this->hub->dispatch($this->envelope('cid-1', 'device-a'));

        $this->hub->onMessage($device, '{"type":"error","error":"invalid_locker","correlationId":"cid-1"}');

        self::assertSame(
            ['type' => 'error', 'error' => 'invalid_locker', 'correlationId' => 'cid-1'],
            $this->responses->published['cid-1'],
        );
    }

    public function testACommandForAnOfflineDeviceFailsAtOnce(): void
    {
        $this->hub->dispatch($this->envelope('cid-1', 'device-a', lockerId: 7));

        self::assertSame(
            ['type' => 'error', 'error' => 'device_offline', 'correlationId' => 'cid-1'],
            $this->responses->published['cid-1'],
        );
        self::assertSame(['command_undeliverable'], $this->activity->eventTypes());
        self::assertSame(0, $this->hub->pendingCount());
    }

    public function testAnExpiredCommandIsDroppedInsteadOfDelivered(): void
    {
        $device = $this->connect(1, 'device-a');
        $envelope = $this->envelope('cid-1', 'device-a', lockerId: 7);
        $this->clock->sleep(6);

        $this->hub->dispatch($envelope);

        self::assertSame(['welcome'], $device->sentTypes());
        self::assertSame([], $this->responses->published);
        self::assertSame(['command_expired'], $this->activity->eventTypes());
    }

    public function testOnlyTheTargetDeviceMayAnswerACommand(): void
    {
        $this->connect(1, 'device-a');
        $intruder = $this->connect(2, 'device-b');
        $this->hub->dispatch($this->envelope('cid-1', 'device-a'));

        $this->hub->onMessage($intruder, '{"type":"command_result","status":"opened","correlationId":"cid-1"}');

        self::assertSame([], $this->responses->published);
        self::assertSame(1, $this->hub->pendingCount());
    }

    public function testAnswersToUnknownCommandsAreIgnored(): void
    {
        $device = $this->connect(1, 'device-a');

        $this->hub->onMessage($device, '{"type":"command_result","status":"opened","correlationId":"nope"}');
        $this->hub->onMessage($device, '{"type":"command_result","status":"opened"}');

        self::assertSame([], $this->responses->published);
    }

    public function testANewConnectionReplacesThePreviousOneOfTheSameDevice(): void
    {
        $old = $this->connect(1, 'device-a');
        $new = $this->connect(2, 'device-a');

        self::assertSame(LockerHub::CLOSE_REPLACED, $old->closedWith[0]);
        self::assertSame(['device-a'], $this->hub->connectedDevices());

        // The old connection's close event must not unregister the new one.
        $this->hub->onClose($old);
        $this->hub->dispatch($this->envelope('cid-1', 'device-a'));
        self::assertSame('command', $new->lastSent()['type']);
    }

    public function testClosingAConnectionUnregistersItsDevice(): void
    {
        $device = $this->connect(1, 'device-a');

        $this->hub->onClose($device);

        self::assertSame([], $this->hub->connectedDevices());
        self::assertSame(0, $this->hub->connectionCount());
    }

    public function testAConnectionThatNeverIdentifiesIsClosed(): void
    {
        $connection = new FakeDeviceConnection(1);
        $this->hub->onOpen($connection);

        $this->clock->sleep(9);
        $this->hub->tick();
        self::assertNull($connection->closedWith);

        $this->clock->sleep(1);
        $this->hub->tick();
        self::assertSame([LockerHub::CLOSE_POLICY_VIOLATION, 'identify timeout'], $connection->closedWith);
    }

    public function testIdentifiedDevicesArePingedAndDroppedWhenSilent(): void
    {
        $device = $this->connect(1, 'device-a');

        $this->clock->sleep(30);
        $this->hub->tick();
        self::assertSame(['type' => 'ping'], $device->lastSent());

        // A pong keeps the device alive.
        $this->clock->sleep(30);
        $this->hub->onMessage($device, '{"type":"pong"}');
        $this->clock->sleep(60);
        $this->hub->tick();
        self::assertNull($device->closedWith);

        $this->clock->sleep(30);
        $this->hub->tick();
        self::assertSame([LockerHub::CLOSE_GOING_AWAY, 'heartbeat timeout'], $device->closedWith);
    }

    public function testLastSeenIsRecordedAtMostOncePerThrottlePeriod(): void
    {
        $device = $this->connect(1, 'device-a');

        $this->clock->sleep(10);
        $this->hub->onMessage($device, '{"type":"pong"}');
        self::assertCount(1, $this->activity->seen);

        $this->clock->sleep(50);
        $this->hub->onMessage($device, '{"type":"pong"}');
        self::assertCount(2, $this->activity->seen);
    }

    public function testUnansweredCommandsAreForgottenAfterTheGracePeriod(): void
    {
        $this->connect(1, 'device-a');
        $this->hub->dispatch($this->envelope('cid-1', 'device-a'));

        // Expires 5 s after dispatch, then 30 s of grace.
        $this->clock->sleep(34);
        $this->hub->tick();
        self::assertSame(1, $this->hub->pendingCount());

        $this->clock->sleep(2);
        $this->hub->tick();
        self::assertSame(0, $this->hub->pendingCount());
    }

    public function testCloseAllClosesEveryConnection(): void
    {
        $a = $this->connect(1, 'device-a');
        $b = new FakeDeviceConnection(2);
        $this->hub->onOpen($b);

        $this->hub->closeAll();

        self::assertSame(LockerHub::CLOSE_GOING_AWAY, $a->closedWith[0]);
        self::assertSame(LockerHub::CLOSE_GOING_AWAY, $b->closedWith[0]);
    }

    public function testDoorEventsAreRecordedAndAnUncommandedOpeningRaisesAnAlert(): void
    {
        $device = $this->connect(1, 'device-a');

        // Opened by our command: expected.
        $this->hub->dispatch(new CommandEnvelope('cid-1', 'device-a', (float) $this->clock->now()->format('U.u') + 5, ['type' => 'command', 'action' => 'open', 'channel' => 2]));
        $this->clock->sleep(3);
        $this->hub->onMessage($device, '{"type":"door_opened","channel":2}');
        // A repeated event changes nothing.
        $this->hub->onMessage($device, '{"type":"door_opened","channel":2}');
        $this->clock->sleep(20);
        $this->hub->onMessage($device, '{"type":"door_closed","channel":2}');

        // Opened with no command: forced.
        $this->clock->sleep(60);
        $this->hub->onMessage($device, '{"type":"door_opened","channel":2}');

        self::assertSame(['door_opened 2', 'door_closed 2', 'door_opened 2', 'alert_door_forced 2'], $this->activity->doorEventTypes());
        self::assertTrue($this->activity->doorEvents[0]['payload']['commanded']);
        self::assertSame(20, $this->activity->doorEvents[1]['payload']['openSeconds']);
        self::assertFalse($this->activity->doorEvents[2]['payload']['commanded']);
        self::assertSame('device-a', $this->activity->doorEvents[3]['deviceId']);
    }

    public function testInvalidDoorMessagesAreRefused(): void
    {
        $device = $this->connect(1, 'device-a');

        foreach (['{"type":"door_opened"}', '{"type":"door_opened","channel":0}', '{"type":"door_closed","channel":"1"}', '{"type":"heartbeat","doors":[{"channel":1,"state":"ajar"}]}', '{"type":"heartbeat","doors":"open"}'] as $message) {
            $this->hub->onMessage($device, $message);
            self::assertSame(['type' => 'error', 'error' => 'invalid_message'], $device->lastSent(), $message);
        }
        self::assertSame([], $this->activity->doorEvents);
    }

    public function testTheHeartbeatCatchesUpWithoutAlertingOnTheFirstState(): void
    {
        $device = $this->connect(1, 'device-a');

        // First heartbeat after the connection: only the open door is worth recording, without alert.
        $this->hub->onMessage($device, '{"type":"heartbeat","doors":[{"channel":1,"state":"closed"},{"channel":2,"state":"open"}]}');
        self::assertSame(['door_opened 2'], $this->activity->doorEventTypes());
        self::assertSame('heartbeat', $this->activity->doorEvents[0]['payload']['source']);

        // A change seen by a later heartbeat (event lost) is recorded, and alerts.
        $this->clock->sleep(30);
        $this->hub->onMessage($device, '{"type":"heartbeat","doors":[{"channel":1,"state":"open"},{"channel":2,"state":"closed"}]}');
        self::assertSame(['door_opened 2', 'door_opened 1', 'alert_door_forced 1', 'door_closed 2'], $this->activity->doorEventTypes());

        // The live state (#89) follows every change, the first closed door included;
        // a heartbeat that changes nothing records nothing.
        $this->hub->onMessage($device, '{"type":"heartbeat","doors":[{"channel":1,"state":"open"},{"channel":2,"state":"closed"}]}');
        self::assertSame(
            ['device-a 1 closed', 'device-a 2 open', 'device-a 1 open', 'device-a 2 closed'],
            $this->activity->doorStates,
        );
    }

    public function testADoorLeftOpenRaisesOneAlert(): void
    {
        $device = $this->connect(1, 'device-a');
        $this->hub->onMessage($device, '{"type":"door_opened","channel":1}');
        $this->activity->doorEvents = [];

        $this->clock->sleep(299);
        $this->hub->tick();
        self::assertSame([], $this->activity->doorEvents);

        $this->clock->sleep(1);
        $this->hub->tick();
        $this->clock->sleep(100);
        $this->hub->tick();

        self::assertSame(['alert_door_left_open 1'], $this->activity->doorEventTypes());
        self::assertSame(300, $this->activity->doorEvents[0]['payload']['openSeconds']);
    }

    public function testOfflineDevicesAreLookedForOncePerInterval(): void
    {
        $this->hub->tick();
        $this->clock->sleep(59);
        $this->hub->tick();
        $this->clock->sleep(1);
        $this->hub->tick();

        self::assertEquals([new \DateTimeImmutable('2026-12-10 10:00:00'), new \DateTimeImmutable('2026-12-10 10:01:00')], $this->activity->offlineChecks);
    }

    private function connect(int $id, string $deviceId): FakeDeviceConnection
    {
        $connection = new FakeDeviceConnection($id);
        $this->hub->onOpen($connection);
        $this->hub->onMessage($connection, json_encode(['type' => 'identify', 'deviceId' => $deviceId, 'secret' => WiredLockers::secret($deviceId)], JSON_THROW_ON_ERROR));

        return $connection;
    }

    private function envelope(string $correlationId, string $deviceId, ?int $lockerId = null): CommandEnvelope
    {
        return new CommandEnvelope(
            $correlationId,
            $deviceId,
            (float) $this->clock->now()->format('U.u') + 5,
            ['type' => 'command', 'action' => 'open', 'locker' => $lockerId ?? 1],
            $lockerId,
        );
    }
}
