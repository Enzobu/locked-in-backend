<?php

namespace App\Tests\Double;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;

/**
 * Small entity factories for the Booking and Payment unit tests.
 */
trait BookingFixtures
{
    private int $customerSequence = 0;

    private function customer(?string $stripeCustomerId = null): Customer
    {
        $customer = (new Customer())
            ->setEmail(sprintf('customer%d@test.com', ++$this->customerSequence))
            ->setFirstname('Ada')
            ->setLastname('Lovelace')
            ->setStripeCustomerId($stripeCustomerId);
        (new \ReflectionProperty(Customer::class, 'id'))->setValue($customer, $this->customerSequence);

        return $customer;
    }

    private function locker(int $priceCents = 1200, ?int $minDuration = 60, ?int $maxDuration = 720, int $surchargePercent = 0): Locker
    {
        $bay = (new LockerBay())
            ->setMinDuration($minDuration)
            ->setMaxDuration($maxDuration)
            ->setOvertimeSurchargePercent($surchargePercent);

        return (new Locker())->setPriceCents($priceCents)->setLockerBay($bay)->setStatus(LockerStatus::AVAILABLE);
    }

    /**
     * A reservation booked with the consent to the off-session charge of the overtime (#92).
     */
    private function reservation(Customer $customer, Locker $locker, string $startsAt, string $endsAt): Reservation
    {
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt(new \DateTimeImmutable($startsAt))
            ->setEndsAt(new \DateTimeImmutable($endsAt))
            ->setCurrency('eur')
            ->setPlannedAmountCents(2400);
        $reservation->recordOffSessionConsent(new \DateTimeImmutable($startsAt), 'v1');

        return $reservation;
    }
}
