<?php

namespace App\Tests\Double\Payment;

use App\Booking\Domain\Entity\Reservation;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Repository\InvoiceRepositoryInterface;
use App\Payment\Domain\Service\CompanyRevenue;

/**
 * In-memory invoices for the use case tests. save() assigns an id; the
 * number series are plain counters.
 */
final class InMemoryInvoiceRepository implements InvoiceRepositoryInterface
{
    /** @var array<int, Invoice> */
    public array $invoices = [];

    /** @var array<string, int> */
    public array $series = [];

    /** @var list<int|null> ids of the reservations locked */
    public array $locked = [];

    private int $nextId = 1;

    public function findById(int $id): ?Invoice
    {
        return $this->invoices[$id] ?? null;
    }

    public function lockReservation(Reservation $reservation): void
    {
        $this->locked[] = $reservation->getId();
    }

    public function findByReservation(Reservation $reservation): array
    {
        return array_values(array_filter($this->invoices, static fn (Invoice $invoice): bool => $invoice->getReservation() === $reservation));
    }

    public function nextNumber(string $series): int
    {
        return $this->series[$series] = ($this->series[$series] ?? 0) + 1;
    }

    public function findNotEmailed(\DateTimeImmutable $issuedBefore, int $limit = 100): array
    {
        return array_values(array_filter(
            $this->invoices,
            static fn (Invoice $invoice): bool => $invoice->getEmailedAt() === null && $invoice->getIssuedAt() <= $issuedBefore && !$invoice->getCustomer()->isAnonymized(),
        ));
    }

    public function findInvoiceableReservationIds(\DateTimeImmutable $updatedSince, int $afterId = 0, int $limit = 100): array
    {
        return [];
    }

    /** @var array<int, CompanyRevenue> revenue returned by revenueByCompany() */
    public array $revenue = [];

    public function revenueByCompany(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $companyId = null): array
    {
        return $companyId === null ? $this->revenue : array_intersect_key($this->revenue, [$companyId => true]);
    }

    public function save(Invoice $invoice): void
    {
        if ($invoice->getId() === null) {
            (new \ReflectionProperty(Invoice::class, 'id'))->setValue($invoice, $this->nextId++);
        }
        $this->invoices[(int) $invoice->getId()] = $invoice;
    }
}
