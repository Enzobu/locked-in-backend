<?php

namespace App\Tests\Unit\Service;

use App\Booking\Domain\Service\ReservationPricingService;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationPricingService::class)]
final class ReservationPricingServiceTest extends TestCase
{
    private function locker(int $priceCents, int $surchargePercent = 0): Locker
    {
        $bay = (new LockerBay())->setOvertimeSurchargePercent($surchargePercent);

        return (new Locker())->setPriceCents($priceCents)->setLockerBay($bay);
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time);
    }

    public function testPlannedAmountIsProRatedPerHour(): void
    {
        $service = new ReservationPricingService();
        $locker = $this->locker(1200); // 12€/hour

        self::assertSame(2400, $service->computePlannedAmountCents($locker, $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T12:00:00Z')));
        self::assertSame(1800, $service->computePlannedAmountCents($locker, $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T11:30:00Z')));
    }

    public function testOvertimeWithinGraceIsFree(): void
    {
        $service = new ReservationPricingService();
        $locker = $this->locker(1200);

        $result = $service->computeOvertime($locker, $this->at('2026-07-01T12:00:00Z'), $this->at('2026-07-01T12:04:00Z'));

        self::assertSame(4, $result['overtimeMinutes']);
        self::assertSame(0, $result['overtimeAmountCents']);
    }

    public function testOvertimeIsBilledInSteps(): void
    {
        $service = new ReservationPricingService();
        $locker = $this->locker(1200); // step price = ceil(1200/4) = 300

        // 20 min over - 5 min grace = 15 billable = 1 step
        $result = $service->computeOvertime($locker, $this->at('2026-07-01T12:00:00Z'), $this->at('2026-07-01T12:20:00Z'));

        self::assertSame(20, $result['overtimeMinutes']);
        self::assertSame(300, $result['overtimeAmountCents']);
    }

    public function testOvertimeAppliesBaySurcharge(): void
    {
        $service = new ReservationPricingService();
        $locker = $this->locker(1200, 50); // +50%

        $result = $service->computeOvertime($locker, $this->at('2026-07-01T12:00:00Z'), $this->at('2026-07-01T12:20:00Z'));

        self::assertSame(450, $result['overtimeAmountCents']); // 300 * 1.5
    }

    /**
     * #97: a started minute is due, the amount is rounded up to the cent.
     */
    public function testAStartedMinuteIsDueAndTheAmountIsRoundedUp(): void
    {
        $service = new ReservationPricingService();
        $locker = $this->locker(1000); // 10€/hour: 16.67 cents a minute

        // 2 h and 1 second: 121 minutes, 2016.67 cents rounded up.
        self::assertSame(2017, $service->computePlannedAmountCents($locker, $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T12:00:01Z')));
        // 1 minute: 16.67 cents rounded up.
        self::assertSame(17, $service->computePlannedAmountCents($locker, $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T10:01:00Z')));
        // An empty window still costs one minute.
        self::assertSame(17, $service->computePlannedAmountCents($locker, $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T10:00:00Z')));
    }

    /**
     * #97: a started overtime step is due; the step price and the surcharge
     * are each rounded up to the cent.
     */
    public function testAStartedOvertimeStepIsDueAndRoundedUp(): void
    {
        $service = new ReservationPricingService();
        $locker = $this->locker(1001, 10); // step price: ceil(1001 / 4) = 251

        // 5 min 1 s over: 6 started minutes, 1 billable, 1 step. 251 * 1.1 = 276.1, rounded up.
        $result = $service->computeOvertime($locker, $this->at('2026-07-01T12:00:00Z'), $this->at('2026-07-01T12:05:01Z'));

        self::assertSame(6, $result['overtimeMinutes']);
        self::assertSame(1, $result['billableMinutes']);
        self::assertSame(277, $result['overtimeAmountCents']);
        self::assertSame(277, $service->overtimeStepAmountCents($locker));
    }
}
