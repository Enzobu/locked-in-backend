<?php

namespace App\Tests\Unit\Booking\Infrastructure\Scheduler;

use App\Booking\Infrastructure\Scheduler\ReservationMaintenanceSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The scheduled jobs run at fixed real intervals (#85): a daily job runs
 * every 24 hours, not at a wall-clock time that the changes of time would
 * skip or repeat.
 */
#[CoversClass(ReservationMaintenanceSchedule::class)]
final class ReservationMaintenanceScheduleTest extends TestCase
{
    public function testEveryJobRunsAtAFixedIntervalAcrossTheChangesOfTime(): void
    {
        $messages = (new ReservationMaintenanceSchedule(new ArrayAdapter()))->getSchedule()->getRecurringMessages();
        self::assertNotEmpty($messages);

        foreach (['2026-03-28T12:00:00+01:00', '2026-10-24T12:00:00+02:00'] as $start) {
            foreach ($messages as $message) {
                $trigger = $message->getTrigger();
                $run = new \DateTimeImmutable($start, new \DateTimeZone('Europe/Paris'));
                $intervals = [];
                for ($i = 0; $i < 3; ++$i) {
                    $next = $trigger->getNextRunDate($run);
                    self::assertNotNull($next);
                    $intervals[] = $next->getTimestamp() - $run->getTimestamp();
                    $run = $next;
                }

                self::assertCount(1, array_unique(array_slice($intervals, 1)), sprintf('%s: %s', $trigger, implode(', ', $intervals)));
                self::assertContains($intervals[2], [60, 300, 3600, 86400], (string) $trigger);
            }
        }
    }
}
