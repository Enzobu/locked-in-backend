<?php

namespace App\Payment\Application\SyncInvoices;

use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Application\Invoicing\InvoiceIssuer;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Repository\InvoiceRepositoryInterface;
use App\Shared\Application\Transaction\TransactionManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Safety net of the invoicing (#91), run by app:invoices:sync: issues the
 * documents due by the reservations updated recently (an event missed by the
 * webhook, a refund made outside of it), then emails the documents whose
 * email failed.
 *
 * Each reservation is handled in its own transaction. An error is logged and
 * stops the run (the entity manager is closed by the rollback): the next run
 * starts again from the same reservations.
 */
final class SyncInvoices
{
    // A document is retried by email only after this delay, so a run never
    // races the request that has just issued it.
    private const EMAIL_RETRY_AFTER = '-10 minutes';

    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly InvoiceIssuer $issuer,
        private readonly TransactionManagerInterface $transactions,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(\DateTimeImmutable $updatedSince): SyncInvoicesResult
    {
        $issued = 0;
        $afterId = 0;

        do {
            $ids = $this->invoices->findInvoiceableReservationIds($updatedSince, $afterId);
            foreach ($ids as $id) {
                $afterId = $id;
                try {
                    $issued += \count($this->issueDue($id));
                } catch (\Throwable $e) {
                    $this->logger->error('Documents of reservation {id} could not be issued: {error}', [
                        'id' => $id,
                        'error' => $e->getMessage(),
                        'exception' => $e,
                    ]);

                    return new SyncInvoicesResult($issued, 0, 1);
                }
            }
        } while ($ids !== []);

        $emailed = 0;
        foreach ($this->invoices->findNotEmailed($this->clock->now()->modify(self::EMAIL_RETRY_AFTER)) as $document) {
            if ($this->issuer->deliver($document)) {
                ++$emailed;
            }
        }

        return new SyncInvoicesResult($issued, $emailed, 0);
    }

    /**
     * Issues what the reservation of this payment (initial, overtime or
     * refunded) is due, in a transaction of its own. Called by the webhook
     * once the event is handled. Returns the number of documents issued.
     */
    public function forPayment(string $paymentId): int
    {
        return $this->transactions->transactional(function () use ($paymentId): int {
            $reservation = $this->reservations->findOneByPaymentId($paymentId);

            return $reservation !== null ? \count($this->issuer->issueDue($reservation)) : 0;
        });
    }

    /**
     * @return list<Invoice>
     */
    private function issueDue(int $reservationId): array
    {
        return $this->transactions->transactional(function () use ($reservationId): array {
            $reservation = $this->reservations->findById($reservationId);

            return $reservation !== null ? $this->issuer->issueDue($reservation) : [];
        });
    }
}
