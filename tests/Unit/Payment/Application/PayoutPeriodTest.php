<?php

namespace App\Tests\Unit\Payment\Application;

use App\Payment\Application\Payout\PayoutPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Calendar months of the payouts in the display time zone, queried as UTC
 * instants, around the changes of time (#85).
 */
#[CoversClass(PayoutPeriod::class)]
final class PayoutPeriodTest extends TestCase
{
    private \DateTimeZone $paris;

    protected function setUp(): void
    {
        $this->paris = new \DateTimeZone('Europe/Paris');
    }

    public function testMarchStartsInWinterTimeAndEndsInSummerTime(): void
    {
        $period = PayoutPeriod::month(new \DateTimeImmutable('2026-03-29T01:30:00Z'), $this->paris);

        self::assertSame('2026-03', $period->label());
        self::assertSame('2026-02-28T23:00:00+00:00', $period->from->format(\DATE_ATOM));
        self::assertSame('2026-03-31T22:00:00+00:00', $period->to->format(\DATE_ATOM));
        self::assertSame('UTC', $period->from->getTimezone()->getName());
    }

    public function testOctoberStartsInSummerTimeAndEndsInWinterTime(): void
    {
        $period = PayoutPeriod::month(new \DateTimeImmutable('2026-10-25T01:30:00Z'), $this->paris);

        self::assertSame('2026-10', $period->label());
        self::assertSame('2026-09-30T22:00:00+00:00', $period->from->format(\DATE_ATOM));
        self::assertSame('2026-10-31T23:00:00+00:00', $period->to->format(\DATE_ATOM));
    }

    public function testTheLastCompleteMonthIsTheOneOfTheDisplayTimeZone(): void
    {
        // April 1 at 00:30 in Paris is still March 31 in UTC: March is complete.
        self::assertSame('2026-03', PayoutPeriod::previousMonth(new \DateTimeImmutable('2026-03-31T22:30:00Z'), $this->paris)->label());
        // March 31 at 23:30 in Paris: March is not complete yet.
        self::assertSame('2026-02', PayoutPeriod::previousMonth(new \DateTimeImmutable('2026-03-31T21:30:00Z'), $this->paris)->label());
    }
}
