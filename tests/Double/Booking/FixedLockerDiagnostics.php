<?php

namespace App\Tests\Double\Booking;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\LockerDiagnostics;
use App\Booking\Domain\Repository\LockerDiagnosticsInterface;

/**
 * Diagnostics chosen by the test: by default a wired, online locker with no
 * opening attempt (failure not confirmed).
 */
final class FixedLockerDiagnostics implements LockerDiagnosticsInterface
{
    public ?string $lastAttemptStatus = null;

    public ?string $deviceIdentifier = 'board-1';

    public function diagnose(Reservation $reservation, \DateTimeImmutable $now): LockerDiagnostics
    {
        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');

        return new LockerDiagnostics(
            lockerStatus: $locker->getStatus(),
            deviceIdentifier: $this->deviceIdentifier,
            deviceLastSeenAt: $now,
            lastOpeningAttempt: $this->lastAttemptStatus !== null ? ['status' => $this->lastAttemptStatus, 'requestedAt' => $now->format(\DateTimeInterface::ATOM), 'error' => null] : null,
            failedOpeningAttempts: $this->lastAttemptStatus === 'failed' ? 1 : 0,
            successfulOpenings: $this->lastAttemptStatus === 'success' ? 1 : 0,
            recentEvents: [],
        );
    }
}
