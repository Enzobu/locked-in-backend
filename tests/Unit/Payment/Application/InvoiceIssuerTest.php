<?php

namespace App\Tests\Unit\Payment\Application;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Company;
use App\Payment\Application\Invoicing\InvoiceIssuer;
use App\Payment\Application\Invoicing\InvoicingSettings;
use App\Payment\Domain\Enum\InvoicePurpose;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\Payment\InMemoryInvoiceRepository;
use App\Tests\Double\Payment\RecordingInvoiceMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class InvoiceIssuerTest extends TestCase
{
    use BookingFixtures;

    private InMemoryInvoiceRepository $invoices;
    private RecordingInvoiceMailer $mailer;
    private MockClock $clock;
    private InvoiceIssuer $issuer;
    private int $reservationId = 0;

    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoiceRepository();
        $this->mailer = new RecordingInvoiceMailer();
        $this->clock = new MockClock('2026-12-31 23:30:00 UTC');
        $this->issuer = new InvoiceIssuer(
            $this->invoices,
            $this->mailer,
            new InvoicingSettings('Locked In', 'SAS au capital de 1 000 €', '1 rue de Rivoli, 75001 Paris', '123456789', 'RCS Paris 123 456 789', 'FR12123456789', 'billing@test', 'Europe/Paris'),
            $this->clock,
            new NullLogger(),
        );
    }

    public function testAConfirmedReservationGetsOneInvoice(): void
    {
        $reservation = $this->paidReservation();

        $issued = $this->issuer->issueDue($reservation);

        self::assertCount(1, $issued);
        $invoice = $issued[0];
        self::assertSame(InvoiceType::INVOICE, $invoice->getType());
        self::assertSame(InvoicePurpose::BOOKING, $invoice->getPurpose());
        // 23:30 UTC on Dec 31 is already the next year in Paris.
        self::assertSame('FA-2027-000001', $invoice->getNumber());
        self::assertSame([2000, 400, 2400, 2000], [$invoice->getAmountExcludingTaxCents(), $invoice->getVatAmountCents(), $invoice->getAmountIncludingTaxCents(), $invoice->getVatRateBasisPoints()]);
        self::assertSame('Ada Lovelace', $invoice->getBuyer()['name']);
        self::assertSame('FR12123456789', $invoice->getSeller()['vatNumber']);
        self::assertSame([$reservation->getId()], $this->invoices->locked);
        self::assertSame(['FA-2027-000001'], $this->mailer->sent);
        self::assertNotNull($invoice->getEmailedAt());

        self::assertSame([], $this->issuer->issueDue($reservation), 'Nothing is issued twice.');
    }

    /**
     * @return iterable<string, array{callable(Reservation): void}>
     */
    public static function notSold(): iterable
    {
        yield 'pending, not paid' => [static function (Reservation $reservation): void {
        }];
        yield 'paid after the cancellation, refunded' => [static function (Reservation $reservation): void {
            $reservation->cancel(new \DateTimeImmutable());
            $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
            $reservation->recordRefund(RefundStatus::SUCCEEDED, 're_1', 2400);
        }];
        yield 'expired' => [static function (Reservation $reservation): void {
            $reservation->expire();
            $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        }];
    }

    /**
     * @param callable(Reservation): void $state
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('notSold')]
    public function testAReservationNeverSoldGetsNothing(callable $state): void
    {
        $reservation = $this->reservationWithLocker();
        $state($reservation);

        self::assertSame([], $this->issuer->issueDue($reservation));
        self::assertSame([], $this->mailer->sent);
    }

    public function testAReservationCancelledAfterItsStartIsInvoiced(): void
    {
        $reservation = $this->paidReservation();
        $reservation->cancel(new \DateTimeImmutable());
        $reservation->recordRefund(RefundStatus::NOT_APPLICABLE);

        self::assertCount(1, $this->issuer->issueDue($reservation));
    }

    public function testTheOvertimeGetsItsOwnInvoiceOnceCharged(): void
    {
        $reservation = $this->paidReservation();
        $reservation->complete(new \DateTimeImmutable('2026-12-20 13:10'), 70, 900);
        $reservation->recordOvertimePayment('pi_overtime', PaymentStatus::PROCESSING);
        $this->issuer->issueDue($reservation);

        self::assertSame([], $this->issuer->issueDue($reservation), 'Not charged yet.');

        $reservation->updateOvertimePaymentStatus(PaymentStatus::SUCCEEDED);
        $issued = $this->issuer->issueDue($reservation);

        self::assertCount(1, $issued);
        self::assertSame(InvoicePurpose::OVERTIME, $issued[0]->getPurpose());
        self::assertSame('FA-2027-000002', $issued[0]->getNumber());
        self::assertSame(900, $issued[0]->getAmountIncludingTaxCents());
        self::assertSame('pi_overtime', $issued[0]->getPaymentId());
        self::assertEquals(new \DateTimeImmutable('2026-12-20 13:10'), $issued[0]->getServiceEndsAt());
    }

    public function testRefundsAreCreditedUpToTheInvoicedAmount(): void
    {
        $reservation = $this->paidReservation();
        [$invoice] = $this->issuer->issueDue($reservation);

        $reservation->recordRefund(RefundStatus::PENDING, 're_1', 1000);
        self::assertSame([], $this->issuer->issueDue($reservation), 'Pending refund: nothing credited yet.');

        $reservation->updateRefund(RefundStatus::SUCCEEDED, 're_1', 1000);
        [$first] = $this->issuer->issueDue($reservation);
        self::assertSame('AV-2027-000001', $first->getNumber());
        self::assertSame(1000, $first->getAmountIncludingTaxCents());
        self::assertSame($invoice, $first->getCreditedInvoice());
        self::assertSame('credit-booking-'.$reservation->getId().'-1', $first->getDocumentKey());
        self::assertSame($invoice->getBuyer(), $first->getBuyer());

        // More than the invoice: capped.
        $reservation->updateRefund(RefundStatus::SUCCEEDED, 're_2', 5000);
        [$second] = $this->issuer->issueDue($reservation);
        self::assertSame(1400, $second->getAmountIncludingTaxCents());
        self::assertSame('re_2', $second->getRefundId());

        self::assertSame([], $this->issuer->issueDue($reservation));
        self::assertSame(['FA-2027-000001', 'AV-2027-000001', 'AV-2027-000002'], $this->mailer->sent);
    }

    public function testAFailedEmailDoesNotPreventTheIssue(): void
    {
        $this->mailer->failing = true;
        $reservation = $this->paidReservation();

        $issued = $this->issuer->issueDue($reservation);

        self::assertCount(1, $issued);
        self::assertNull($issued[0]->getEmailedAt());

        $this->mailer->failing = false;
        self::assertTrue($this->issuer->deliver($issued[0]));
        self::assertNotNull($issued[0]->getEmailedAt());
    }

    public function testAnAnonymizedCustomerIsInvoicedButNotEmailed(): void
    {
        $reservation = $this->paidReservation();
        $reservation->getCustomer()?->anonymize(new \DateTimeImmutable());

        $issued = $this->issuer->issueDue($reservation);

        self::assertCount(1, $issued);
        self::assertSame([], $this->mailer->sent);
        self::assertNull($issued[0]->getEmailedAt());
    }

    private function reservationWithLocker(): Reservation
    {
        $locker = $this->locker()->setNumber(7);
        $locker->getLockerBay()?->setName('Gare du Nord')->setCompany((new Company())->setName('Operator'));
        $reservation = $this->reservation($this->customer(), $locker, '2026-12-20 10:00', '2026-12-20 12:00');
        (new \ReflectionProperty(Reservation::class, 'id'))->setValue($reservation, ++$this->reservationId);

        return $reservation;
    }

    private function paidReservation(): Reservation
    {
        $reservation = $this->reservationWithLocker();
        $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();

        return $reservation;
    }
}
