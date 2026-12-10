<?php

namespace App\Booking\Application\RetryOvertimeCharges;

use App\Booking\Application\OvertimeCharger;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;

/**
 * Retries the declined off-session overtime charges (#75): at most
 * MAX_ATTEMPTS charges per reservation, RETRY_DELAY_HOURS apart. A charge that
 * needs the customer (authentication) is not retried: the customer settles it
 * in the app (SettleOvertime), and cannot book again until then.
 */
final class RetryOvertimeCharges
{
    public const MAX_ATTEMPTS = 3;
    public const RETRY_DELAY_HOURS = 6;

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly OvertimeCharger $overtimeCharger,
    ) {
    }

    /**
     * @return array{retried: int, paid: int}
     */
    public function __invoke(\DateTimeImmutable $now): array
    {
        $retried = 0;
        $paid = 0;
        $attemptedBefore = $now->modify(sprintf('-%d hours', self::RETRY_DELAY_HOURS));

        foreach ($this->reservations->findRetryableOvertimeCharges($attemptedBefore, self::MAX_ATTEMPTS) as $reservation) {
            // An anonymized customer (#66) has no payment account any more.
            if ($reservation->getCustomer()?->isAnonymized() ?? true) {
                continue;
            }

            ++$retried;
            if ($this->overtimeCharger->charge($reservation, $now)) {
                ++$paid;
            }
            $this->reservations->save($reservation);
        }

        return ['retried' => $retried, 'paid' => $paid];
    }
}
