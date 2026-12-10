<?php

namespace App\Booking\Application\OpenReservationLocker;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\TooManyOpeningAttempts;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Application\RecordRefusedOpening\RecordRefusedOpening;
use App\Device\Application\RecordRefusedOpening\RecordRefusedOpeningCommand;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Throttling and journal of the locker opening attempts (#58).
 *
 * - per customer: every request counts, refused ones included, so a customer
 *   cannot probe reservations or lockers;
 * - per locker: only the commands actually sent to the device count, so
 *   someone else's refused attempts never lock the owner out.
 */
final class LockerOpeningAttempts
{
    public function __construct(
        private readonly RateLimiterFactoryInterface $lockerOpeningCustomerLimiter,
        private readonly RateLimiterFactoryInterface $lockerOpeningLockerLimiter,
        private readonly RecordRefusedOpening $recordRefusedOpening,
    ) {
    }

    /**
     * @throws TooManyOpeningAttempts
     */
    public function throttleCustomer(Customer $customer): void
    {
        $limit = $this->lockerOpeningCustomerLimiter->create('customer-'.$customer->getId())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyOpeningAttempts($limit->getRetryAfter());
        }
    }

    /**
     * @throws TooManyOpeningAttempts
     */
    public function throttleLocker(Locker $locker): void
    {
        $limit = $this->lockerOpeningLockerLimiter->create('locker-'.$locker->getId())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyOpeningAttempts($limit->getRetryAfter());
        }
    }

    /**
     * Records the refused attempt in the locker's journal, then throws the refusal.
     */
    public function refuse(\DomainException $refusal, Locker $locker, Customer $customer, ?Reservation $reservation = null): never
    {
        ($this->recordRefusedOpening)(new RecordRefusedOpeningCommand(
            locker: $locker,
            requestedBy: $customer,
            reason: $refusal->getMessage(),
            reservation: $reservation,
        ));

        throw $refusal;
    }
}
