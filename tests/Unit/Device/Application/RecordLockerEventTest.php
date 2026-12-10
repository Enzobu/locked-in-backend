<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Device\Domain\Enum\LockerEventType;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Device\Application\RecordLockerEvent\RecordLockerEvent;
use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class RecordLockerEventTest extends TestCase
{
    public function testRecordsTheEventOnTheLocker(): void
    {
        $locker = new Locker();
        $events = $this->events();
        $occurredAt = new \DateTimeImmutable('2026-12-10 10:00:00');

        $event = (new RecordLockerEvent($this->lockers([5 => $locker]), $events))(
            new RecordLockerEventCommand(5, LockerEventType::COMMAND_RESULT, ['status' => 'opened'], $occurredAt),
        );

        self::assertNotNull($event);
        self::assertSame([$event], $events->saved);
        self::assertSame($locker, $event->getLocker());
        self::assertSame(LockerEventType::COMMAND_RESULT, $event->getType());
        self::assertSame(['status' => 'opened'], $event->getPayload());
        self::assertSame($occurredAt, $event->getOccurredAt());
    }

    public function testDropsTheEventOfAnUnknownLocker(): void
    {
        $events = $this->events();

        $event = (new RecordLockerEvent($this->lockers([]), $events))(
            new RecordLockerEventCommand(5, LockerEventType::COMMAND_SENT, [], new \DateTimeImmutable()),
        );

        self::assertNull($event);
        self::assertSame([], $events->saved);
    }

    /**
     * @param array<int, Locker> $lockers
     */
    private function lockers(array $lockers): LockerRepositoryInterface
    {
        return new class ($lockers) implements LockerRepositoryInterface {
            /** @param array<int, Locker> $lockers */
            public function __construct(private readonly array $lockers)
            {
            }

            public function findById(int $id): ?Locker
            {
                return $this->lockers[$id] ?? null;
            }

            public function save(Locker $locker): void
            {
            }
        };
    }

    private function events(): object
    {
        return new class () implements LockerEventRepositoryInterface {
            /** @var list<LockerEvent> */
            public array $saved = [];

            public function save(LockerEvent $event): void
            {
                $this->saved[] = $event;
            }
        };
    }
}
