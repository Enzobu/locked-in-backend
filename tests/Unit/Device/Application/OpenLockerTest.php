<?php

namespace App\Tests\Unit\Device\Application;

use App\Device\Domain\Enum\LockerActionType;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\OpenLocker\OpenLockerCommand;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Identity\Domain\Entity\Customer;
use App\Tests\Double\Device\InMemoryLockerGateway;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenLockerTest extends TestCase
{
    private InMemoryLockerGateway $gateway;
    private InMemoryLockerActionRepository $actions;
    private OpenLocker $openLocker;

    protected function setUp(): void
    {
        $this->gateway = new InMemoryLockerGateway();
        $this->actions = new InMemoryLockerActionRepository();
        $this->openLocker = new OpenLocker($this->gateway, $this->actions);
    }

    public function testOpensTheLockerAndRecordsASuccessfulAction(): void
    {
        $locker = WiredLockers::on('device-a');
        $customer = new Customer();

        $result = ($this->openLocker)(new OpenLockerCommand($locker, $customer));

        self::assertSame(LockerCommandOutcome::OPENED, $result->outcome);
        self::assertSame('device-a', $result->deviceId);
        self::assertSame([$locker], $this->gateway->openedLockers);

        $action = $this->singleAction();
        self::assertSame($locker, $action->getLocker());
        self::assertSame(LockerActionType::OPEN, $action->getType());
        self::assertSame($customer, $action->getRequestedByCustomer());
        self::assertNull($action->getRequestedByUser());
        self::assertSame(LockerActionStatus::SUCCESS, $action->getStatus());
        self::assertNotNull($action->getProcessedAt());
        self::assertNull($action->getErrorMessage());
        // The attempt is stored before the command is sent, then completed.
        self::assertSame([LockerActionStatus::PENDING, LockerActionStatus::SUCCESS], $this->actions->savedStatuses);
    }

    public function testAnAlreadyOpenDoorIsASuccess(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::ALREADY_OPEN);

        $result = ($this->openLocker)(new OpenLockerCommand(new Locker()));

        self::assertSame(LockerCommandOutcome::ALREADY_OPEN, $result->outcome);
        self::assertSame(LockerActionStatus::SUCCESS, $this->singleAction()->getStatus());
        self::assertNull($this->singleAction()->getRequestedByCustomer());
    }

    /**
     * @return iterable<string, array{LockerCommandOutcome, ?string, string}>
     */
    public static function failures(): iterable
    {
        yield 'device failure' => [LockerCommandOutcome::FAILED, 'jammed', 'jammed'];
        yield 'timeout' => [LockerCommandOutcome::TIMEOUT, 'timeout', 'timeout'];
        yield 'failure without reason' => [LockerCommandOutcome::FAILED, null, 'failed'];
    }

    #[DataProvider('failures')]
    public function testAFailureIsReturnedAndRecorded(LockerCommandOutcome $outcome, ?string $error, string $expectedMessage): void
    {
        $this->gateway->willAnswer($outcome, $error);

        $result = ($this->openLocker)(new OpenLockerCommand(new Locker()));

        self::assertSame($outcome, $result->outcome);
        self::assertFalse($result->isSuccessful());

        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::FAILED, $action->getStatus());
        self::assertSame($expectedMessage, $action->getErrorMessage());
        self::assertNotNull($action->getProcessedAt());
    }

    public function testAGatewayErrorIsRecordedThenRethrown(): void
    {
        $this->gateway->willThrow(new \RuntimeException('Redis is down'));

        try {
            ($this->openLocker)(new OpenLockerCommand(new Locker()));
            self::fail('The gateway exception must bubble up.');
        } catch (\RuntimeException $e) {
            self::assertSame('Redis is down', $e->getMessage());
        }

        $action = $this->singleAction();
        self::assertSame(LockerActionStatus::FAILED, $action->getStatus());
        self::assertSame('Redis is down', $action->getErrorMessage());
    }

    private function singleAction(): LockerAction
    {
        self::assertCount(1, $this->actions->actions);

        return $this->actions->actions[0];
    }
}
