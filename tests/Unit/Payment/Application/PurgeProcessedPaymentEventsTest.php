<?php

namespace App\Tests\Unit\Payment\Application;

use App\Payment\Application\PurgeProcessedPaymentEvents\PurgeProcessedPaymentEvents;
use App\Payment\Domain\Repository\ProcessedPaymentEventRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PurgeProcessedPaymentEvents::class)]
final class PurgeProcessedPaymentEventsTest extends TestCase
{
    private ProcessedPaymentEventRepositoryInterface $events;

    /** @var list<\DateTimeImmutable> */
    private array $purgedBefore = [];

    protected function setUp(): void
    {
        $this->events = new class ($this->purgedBefore) implements ProcessedPaymentEventRepositoryInterface {
            /** @param list<\DateTimeImmutable> $purgedBefore */
            public function __construct(private array &$purgedBefore)
            {
            }

            public function markProcessed(string $eventId, string $type, \DateTimeImmutable $processedAt): bool
            {
                return true;
            }

            public function deleteProcessedBefore(\DateTimeImmutable $before): int
            {
                $this->purgedBefore[] = $before;

                return 2;
            }
        };
    }

    public function testForgetsTheEventsProcessedBeforeTheRetention(): void
    {
        $now = new \DateTimeImmutable('2026-12-31 12:00');

        self::assertSame(2, (new PurgeProcessedPaymentEvents($this->events))($now));
        self::assertEquals([new \DateTimeImmutable('2026-12-01 12:00')], $this->purgedBefore);
    }

    public function testRefusesARetentionShorterThanTheResendWindow(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new PurgeProcessedPaymentEvents($this->events))(new \DateTimeImmutable(), 29);
    }
}
