<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\OpenLockerRemotely\OpenLockerRemotely;
use App\Device\Application\OpenLockerRemotely\OpenLockerRemotelyCommand;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Domain\Exception\MissingOpeningReason;
use App\Identity\Domain\Entity\User;
use App\Tests\Double\Device\InMemoryLockerGateway;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Remote opening by a back-office user (#89).
 */
final class OpenLockerRemotelyTest extends TestCase
{
    private InMemoryLockerGateway $gateway;
    private InMemoryLockerActionRepository $actions;
    private OpenLockerRemotely $open;

    protected function setUp(): void
    {
        $this->gateway = new InMemoryLockerGateway();
        $this->actions = new InMemoryLockerActionRepository();
        $this->open = new OpenLockerRemotely(new OpenLocker($this->gateway, $this->actions));
    }

    public function testOpensAndRecordsWhoAndWhy(): void
    {
        $locker = WiredLockers::on('device-a', 3)->setStatus(LockerStatus::OUT_OF_ORDER);
        $operator = (new User())->setEmail('operator@test.com');

        $opening = ($this->open)(new OpenLockerRemotelyCommand($locker, $operator, '  Customer stuck, phone call #42 '));

        self::assertSame(LockerCommandOutcome::OPENED, $opening->result->outcome);
        // No reservation rule: even an out-of-order locker opens (maintenance).
        self::assertSame([$locker], $this->gateway->openedLockers);
        self::assertSame([$opening->action], $this->actions->actions);
        self::assertSame($operator, $opening->action->getRequestedByUser());
        self::assertNull($opening->action->getRequestedByCustomer());
        self::assertNull($opening->action->getReservation());
        self::assertSame('Customer stuck, phone call #42', $opening->action->getReason());
        self::assertSame(LockerActionStatus::SUCCESS, $opening->action->getStatus());
    }

    public function testAFailureIsRecordedAndReturned(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::TIMEOUT, 'device_offline');

        $opening = ($this->open)(new OpenLockerRemotelyCommand(WiredLockers::on(), new User(), 'Maintenance'));

        self::assertSame(LockerCommandOutcome::TIMEOUT, $opening->result->outcome);
        self::assertSame(LockerActionStatus::FAILED, $opening->action->getStatus());
        self::assertSame('device_offline', $opening->action->getErrorMessage());
        self::assertSame('Maintenance', $opening->action->getReason());
    }

    #[DataProvider('invalidReasons')]
    public function testAReasonIsMandatory(string $reason): void
    {
        try {
            ($this->open)(new OpenLockerRemotelyCommand(WiredLockers::on(), new User(), $reason));
            self::fail('A remote opening without reason must be refused.');
        } catch (MissingOpeningReason) {
        }

        self::assertSame([], $this->gateway->openedLockers);
        self::assertSame([], $this->actions->actions);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidReasons(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['    '];
        yield 'too short' => [' ab '];
        yield 'too long' => [str_repeat('a', 501)];
    }
}
