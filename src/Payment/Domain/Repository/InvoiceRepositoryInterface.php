<?php

namespace App\Payment\Domain\Repository;

use App\Booking\Domain\Entity\Reservation;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Service\CompanyRevenue;

/**
 * Persistence of the invoices and credit notes (#91).
 */
interface InvoiceRepositoryInterface
{
    public function findById(int $id): ?Invoice;

    /**
     * Locks the reservation row until the end of the current transaction, so
     * two processes never issue the documents of a reservation at the same time.
     *
     * @throws \LogicException outside a transaction
     */
    public function lockReservation(Reservation $reservation): void;

    /**
     * Invoices and credit notes of the reservation, in issue order.
     *
     * @return list<Invoice>
     */
    public function findByReservation(Reservation $reservation): array;

    /**
     * Next number of the series, taken under a row lock held until the end
     * of the current transaction: the series has no gaps (a rollback gives
     * the number back) and no duplicates.
     *
     * @throws \LogicException outside a transaction
     */
    public function nextNumber(string $series): int;

    /**
     * Documents not emailed yet, issued at or before $issuedBefore, of
     * customers who are not anonymized.
     *
     * @return list<Invoice>
     */
    public function findNotEmailed(\DateTimeImmutable $issuedBefore, int $limit = 100): array;

    /**
     * Ids of the reservations updated at or after $updatedSince whose initial
     * payment, overtime charge or refund succeeded: those that may be due a
     * document. Ordered by id, after $afterId.
     *
     * @return list<int>
     */
    public function findInvoiceableReservationIds(\DateTimeImmutable $updatedSince, int $afterId = 0, int $limit = 100): array;

    /**
     * Sales and refunds of each company with at least one document issued in
     * [$from, $to[ (#98), by company id. Only the company $companyId when given.
     *
     * @return array<int, CompanyRevenue>
     */
    public function revenueByCompany(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $companyId = null): array;

    public function save(Invoice $invoice): void;
}
