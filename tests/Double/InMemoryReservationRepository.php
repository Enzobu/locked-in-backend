<?php

namespace App\Tests\Double;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Repository\HeldSlotsInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * In-memory reservations for the use case tests. save() assigns an id, as the database would.
 */
final class InMemoryReservationRepository implements ReservationRepositoryInterface, HeldSlotsInterface
{
    /** @var array<int, Reservation> */
    public array $reservations = [];

    public int $saveCount = 0;

    private int $nextId = 1;

    public function add(Reservation $reservation): Reservation
    {
        $this->save($reservation);
        $this->saveCount = 0;

        return $reservation;
    }

    public function findById(int $id): ?Reservation
    {
        return $this->reservations[$id] ?? null;
    }

    public function findOneByPaymentId(string $paymentId): ?Reservation
    {
        foreach ($this->reservations as $reservation) {
            if ($reservation->getPaymentIntentId() === $paymentId) {
                return $reservation;
            }
        }
        foreach ($this->reservations as $reservation) {
            if ($reservation->getOvertimePaymentIntentId() === $paymentId) {
                return $reservation;
            }
        }

        return null;
    }

    public function findOverlapping(Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?int $excludeReservationId = null): array
    {
        return array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getLocker() === $locker
                && in_array($r->getStatus(), ReservationStatus::slotHolding(), true)
                && $r->getStartsAt() < $endsAt
                && $r->getEndsAt() > $startsAt
                && $r->getId() !== $excludeReservationId,
        ));
    }

    public function lockerIdsHoldingSlot(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?array $lockerIds = null): array
    {
        $ids = [];
        foreach ($this->reservations as $r) {
            $id = (int) $r->getLocker()?->getId();
            if (in_array($r->getStatus(), ReservationStatus::slotHolding(), true)
                && $r->getStartsAt() < $endsAt
                && $r->getEndsAt() > $startsAt
                && ($lockerIds === null || in_array($id, $lockerIds, true))) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    public function hasOccupyingReservation(Locker $locker, \DateTimeImmutable $now): bool
    {
        foreach ($this->onLocker($locker, ReservationStatus::paidAndOpen()) as $r) {
            if ($r->getStartsAt() <= $now && $r->getEndsAt() > $now) {
                return true;
            }
        }

        return false;
    }

    public function hasActiveReservation(Locker $locker, \DateTimeImmutable $now): bool
    {
        foreach ($this->onLocker($locker, ReservationStatus::paidAndOpen()) as $r) {
            if ($r->getEndsAt() > $now) {
                return true;
            }
        }

        return false;
    }

    public function hasOtherActiveReservation(Locker $locker, int $excludeReservationId): bool
    {
        foreach ($this->onLocker($locker, [ReservationStatus::ACTIVE]) as $r) {
            if ($r->getId() !== $excludeReservationId) {
                return true;
            }
        }

        return false;
    }

    public function findReusablePending(Customer $customer, Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): ?Reservation
    {
        foreach ($this->onLocker($locker, [ReservationStatus::PENDING]) as $r) {
            if ($r->isOwnedBy($customer) && $r->getStartsAt() == $startsAt && $r->getEndsAt() == $endsAt) {
                return $r;
            }
        }

        return null;
    }

    public function findExpirablePending(\DateTimeImmutable $threshold, int $limit = 100): array
    {
        return array_slice(array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getStatus() === ReservationStatus::PENDING && $r->getCreatedAt() <= $threshold,
        )), 0, $limit);
    }

    public function findEndedConfirmed(\DateTimeImmutable $now, int $limit = 100): array
    {
        return array_slice(array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getStatus() === ReservationStatus::CONFIRMED && $r->getEndsAt() <= $now,
        )), 0, $limit);
    }

    public function findOverdueActive(\DateTimeImmutable $endedBefore, int $limit = 100): array
    {
        return array_slice(array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getStatus() === ReservationStatus::ACTIVE && $r->getEndsAt() <= $endedBefore,
        )), 0, $limit);
    }

    public function findActiveEndingBefore(\DateTimeImmutable $endsBefore, int $limit = 100): array
    {
        $found = array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getStatus() === ReservationStatus::ACTIVE
                && $r->getEndsAt() <= $endsBefore
                && $r->getLastReminder() !== ReservationReminder::OVERTIME,
        ));
        usort($found, static fn (Reservation $a, Reservation $b): int => $a->getEndsAt() <=> $b->getEndsAt());

        return array_slice($found, 0, $limit);
    }

    public function findRetryableOvertimeCharges(\DateTimeImmutable $attemptedBefore, int $maxAttempts, int $limit = 100): array
    {
        return array_slice(array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getStatus() === ReservationStatus::COMPLETED
                && $r->getOvertimePaymentStatus() === PaymentStatus::FAILED
                && $r->getOvertimeChargeAttempts() < $maxAttempts
                && ($r->getOvertimeChargeAttemptedAt() === null || $r->getOvertimeChargeAttemptedAt() <= $attemptedBefore),
        )), 0, $limit);
    }

    public function hasOutstandingOvertime(Customer $customer): bool
    {
        foreach ($this->findByCustomer($customer) as $r) {
            if ($r->hasOutstandingOvertime()) {
                return true;
            }
        }

        return false;
    }

    public function findByCustomer(Customer $customer): array
    {
        return array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->isOwnedBy($customer),
        ));
    }

    public function save(Reservation $reservation): void
    {
        ++$this->saveCount;
        if ($reservation->getId() === null) {
            (new \ReflectionProperty(Reservation::class, 'id'))->setValue($reservation, $this->nextId++);
        }
        $this->reservations[(int) $reservation->getId()] = $reservation;
    }

    /**
     * @param list<ReservationStatus> $statuses
     *
     * @return list<Reservation>
     */
    private function onLocker(Locker $locker, array $statuses): array
    {
        return array_values(array_filter(
            $this->reservations,
            static fn (Reservation $r): bool => $r->getLocker() === $locker && in_array($r->getStatus(), $statuses, true),
        ));
    }
}
