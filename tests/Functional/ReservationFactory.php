<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Builds reservations in a given state directly in the database, through the
 * entity's transitions (no API call, no payment provider).
 */
trait ReservationFactory
{
    private int $paymentSequence = 0;

    /**
     * @param 'pending'|'confirmed'|'active'|'cancelled'|'completed'|'expired'|'confirmed_without_payment' $state
     */
    protected function createReservation(
        Customer $customer,
        Locker $locker,
        string $state = 'confirmed',
        string $startsAt = '-1 hour',
        string $endsAt = '+1 hour',
    ): Reservation {
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt(new \DateTimeImmutable($startsAt))
            ->setEndsAt(new \DateTimeImmutable($endsAt))
            ->setCurrency('eur')
            ->setPlannedAmountCents(2400);
        // Booked with the consent to the off-session overtime charge (#92).
        $reservation->recordOffSessionConsent(new \DateTimeImmutable($startsAt), 'test');

        if ($state === 'confirmed_without_payment') {
            // Confirmed by a payment event that carried no PaymentIntent id.
            $reservation->confirmPayment();
        } elseif ($state !== 'pending' && $state !== 'expired') {
            $reservation->recordPayment('pi_test_'.++$this->paymentSequence, PaymentStatus::PENDING);
            $reservation->confirmPayment();
        }

        match ($state) {
            'active' => $reservation->start(),
            'cancelled' => $reservation->cancel(new \DateTimeImmutable()),
            'completed' => $reservation->complete(new \DateTimeImmutable(), 0, 0),
            'expired' => $reservation->expire(),
            default => null,
        };

        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }
}
