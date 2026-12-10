<?php

namespace App\Booking\Domain\Repository;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;

/**
 * Persistence contract used by the Booking and Payment use cases.
 * Implemented by the Doctrine repository in Infrastructure.
 */
interface ReservationRepositoryInterface
{
    public function findById(int $id): ?Reservation;

    /**
     * The reservation paid by this payment, as initial payment or overtime charge.
     */
    public function findOneByPaymentId(string $paymentId): ?Reservation;

    /**
     * Reservations on the locker that hold a slot overlapping the window.
     *
     * @return list<Reservation>
     */
    public function findOverlapping(Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?int $excludeReservationId = null): array;

    /**
     * True when a confirmed or active reservation covers $now.
     */
    public function hasOccupyingReservation(Locker $locker, \DateTimeImmutable $now): bool;

    /**
     * True when a confirmed or active reservation has not ended yet.
     */
    public function hasActiveReservation(Locker $locker, \DateTimeImmutable $now): bool;

    /**
     * True when another reservation on the locker is ACTIVE (in use, not closed yet).
     */
    public function hasOtherActiveReservation(Locker $locker, int $excludeReservationId): bool;

    /**
     * An existing PENDING reservation for the exact same customer, locker and window.
     */
    public function findReusablePending(Customer $customer, Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): ?Reservation;

    /**
     * PENDING reservations created at or before $threshold.
     *
     * @return list<Reservation>
     */
    public function findExpirablePending(\DateTimeImmutable $threshold, int $limit = 100): array;

    /**
     * CONFIRMED reservations whose slot ended at or before $now: never opened,
     * they are completed automatically.
     *
     * @return list<Reservation>
     */
    public function findEndedConfirmed(\DateTimeImmutable $now, int $limit = 100): array;

    /**
     * ACTIVE reservations whose slot ended at or before $endedBefore: still not
     * closed by the customer, they are closed automatically.
     *
     * @return list<Reservation>
     */
    public function findOverdueActive(\DateTimeImmutable $endedBefore, int $limit = 100): array;

    /**
     * ACTIVE reservations ending at or before $endsBefore whose last reminder
     * is not sent yet (#93), the earliest end first.
     *
     * @return list<Reservation>
     */
    public function findActiveEndingBefore(\DateTimeImmutable $endsBefore, int $limit = 100): array;

    /**
     * COMPLETED reservations whose off-session overtime charge failed, with
     * fewer than $maxAttempts attempts, the last one at or before $attemptedBefore.
     *
     * @return list<Reservation>
     */
    public function findRetryableOvertimeCharges(\DateTimeImmutable $attemptedBefore, int $maxAttempts, int $limit = 100): array;

    /**
     * True when one of the customer's reservations has an unpaid overtime
     * (see Reservation::hasOutstandingOvertime()).
     */
    public function hasOutstandingOvertime(Customer $customer): bool;

    /**
     * Every reservation of the customer, oldest first.
     *
     * @return list<Reservation>
     */
    public function findByCustomer(Customer $customer): array;

    /**
     * Persists the reservation and flushes every pending change.
     */
    public function save(Reservation $reservation): void;
}
