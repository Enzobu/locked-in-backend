<?php

namespace App\Tests\Functional;

use App\Booking\Application\RefundReservation\RefundReservation;
use App\Booking\Application\RefundReservation\RefundReservationCommand;
use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\InvoicePurpose;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Invoices and credit notes (#91): issued from the payment webhook, numbered
 * without gaps, emailed with the PDF, downloaded by the customer.
 */
final class InvoiceTest extends AbstractApiTestCase
{
    private Customer $customer;
    private Locker $locker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->createCustomer('invoiced@test.com');
        $this->locker = $this->createLocker(priceCents: 1200);
    }

    public function testAConfirmedPaymentIssuesAnInvoiceAndEmailsItWithThePdf(): void
    {
        $id = $this->pendingReservation('pi_1');

        $response = $this->paymentSucceeded('pi_1', $id);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $invoices = $this->documents();
        self::assertCount(1, $invoices);
        $invoice = $invoices[0];
        self::assertSame(InvoiceType::INVOICE, $invoice->getType());
        self::assertSame(InvoicePurpose::BOOKING, $invoice->getPurpose());
        self::assertSame($this->series('FA').'-000001', $invoice->getNumber());
        self::assertSame(2400, $invoice->getAmountIncludingTaxCents());
        self::assertSame(2000, $invoice->getAmountExcludingTaxCents());
        self::assertSame(400, $invoice->getVatAmountCents());
        self::assertSame(2000, $invoice->getVatRateBasisPoints());
        self::assertSame('pi_1', $invoice->getPaymentId());
        self::assertSame('Test Customer', $invoice->getBuyer()['name']);
        self::assertSame('FR00000000000', $invoice->getSeller()['vatNumber']);
        self::assertStringContainsString('Location du casier n° '.$this->locker->getNumber(), $invoice->getDescription());
        self::assertNotNull($invoice->getEmailedAt());

        $email = $this->invoiceEmail('invoice_issued');
        self::assertSame('Votre facture '.$invoice->getNumber(), $email->getSubject());
        $attachment = $this->pdfAttachment($email);
        self::assertSame($invoice->getNumber().'.pdf', $attachment->getFilename());
        self::assertStringStartsWith('%PDF-', $attachment->getBody());
    }

    public function testAReplayedOrLaterEventIssuesNoSecondInvoice(): void
    {
        $id = $this->pendingReservation('pi_1');

        $this->paymentSucceeded('pi_1', $id, 'evt_same');
        $this->paymentSucceeded('pi_1', $id, 'evt_same');
        // Another event of the same payment (Stripe may send several).
        $this->paymentSucceeded('pi_1', $id);

        self::assertCount(1, $this->documents());
        self::assertCount(1, $this->invoiceEmails('invoice_issued'));
    }

    public function testInvoicesAreNumberedInSequence(): void
    {
        $first = $this->pendingReservation('pi_1', 1);
        $second = $this->pendingReservation('pi_2', 2);

        $this->paymentSucceeded('pi_1', $first);
        $this->paymentSucceeded('pi_2', $second);

        self::assertSame(
            [$this->series('FA').'-000001', $this->series('FA').'-000002'],
            array_map(static fn (Invoice $invoice) => $invoice->getNumber(), $this->documents()),
        );
    }

    public function testAPaymentArrivingAfterTheCancellationIsNotInvoiced(): void
    {
        $this->useInMemoryPaymentGateway();
        $id = $this->pendingReservation('pi_1');
        $reservation = $this->reservation($id);
        $reservation->cancel(new \DateTimeImmutable());
        $this->em->flush();

        $this->paymentSucceeded('pi_1', $id);

        self::assertSame(RefundStatus::SUCCEEDED, $this->reservation($id)->getRefundStatus());
        self::assertSame([], $this->documents());
    }

    public function testARefundIssuesACreditNoteForTheRefundedAmount(): void
    {
        $id = $this->pendingReservation('pi_1');
        $this->paymentSucceeded('pi_1', $id);

        // Partial refund, then the rest (Stripe reports the running total).
        $this->chargeRefunded('pi_1', 1000, 're_1');
        $this->chargeRefunded('pi_1', 2400, 're_2');
        // Replayed total: nothing more to credit.
        $this->chargeRefunded('pi_1', 2400, 're_2');

        $documents = $this->documents();
        self::assertCount(3, $documents);
        [$invoice, $partial, $rest] = $documents;
        self::assertSame(InvoiceType::CREDIT_NOTE, $partial->getType());
        self::assertSame($this->series('AV').'-000001', $partial->getNumber());
        self::assertSame($invoice->getId(), $partial->getCreditedInvoice()?->getId());
        self::assertSame(1000, $partial->getAmountIncludingTaxCents());
        self::assertSame(833, $partial->getAmountExcludingTaxCents());
        self::assertSame(167, $partial->getVatAmountCents());
        self::assertStringContainsString('Remboursement partiel de la facture '.$invoice->getNumber(), $partial->getDescription());
        self::assertSame($this->series('AV').'-000002', $rest->getNumber());
        self::assertSame(1400, $rest->getAmountIncludingTaxCents());
        self::assertSame('re_2', $rest->getRefundId());

        $email = $this->invoiceEmail('credit_note_issued');
        self::assertSame('Votre avoir '.$rest->getNumber(), $email->getSubject());
        self::assertStringContainsString($invoice->getNumber(), (string) $email->getTextBody());
        self::assertCount(2, $this->invoiceEmails('credit_note_issued'));
    }

    public function testSupportRefundsAreCreditedOneByOne(): void
    {
        $this->useInMemoryPaymentGateway();
        $id = $this->pendingReservation('pi_1');
        $this->paymentSucceeded('pi_1', $id);
        $operator = $this->createBackOfficeUser('ops@test.com', roles: ['ROLE_ADMIN']);
        $refund = static::getContainer()->get(RefundReservation::class);

        // #88: partial refunds by the support, accepted at once by Stripe.
        $refund($this->reservation($id), new RefundReservationCommand($this->em->find(User::class, $operator->getId()), 'Gesture', 500));
        $this->em->flush();
        $this->runSync();
        $refund($this->reservation($id), new RefundReservationCommand($this->em->find(User::class, $operator->getId()), 'The rest'));
        $this->em->flush();
        $this->runSync();

        $creditNotes = array_values(array_filter($this->documents(), static fn (Invoice $document) => $document->getType() === InvoiceType::CREDIT_NOTE));
        self::assertSame([500, 1900], array_map(static fn (Invoice $note) => $note->getAmountIncludingTaxCents(), $creditNotes));
        self::assertCount(2, $this->invoiceEmails('credit_note_issued'));
    }

    public function testAPendingOrFailedRefundIssuesNoCreditNote(): void
    {
        $id = $this->pendingReservation('pi_1');
        $this->paymentSucceeded('pi_1', $id);

        $this->postStripeEvent('refund.updated', ['id' => 're_1', 'object' => 'refund', 'payment_intent' => 'pi_1', 'status' => 'pending', 'amount' => 2400]);
        $this->postStripeEvent('refund.failed', ['id' => 're_1', 'object' => 'refund', 'payment_intent' => 'pi_1', 'status' => 'failed', 'amount' => 2400]);

        self::assertCount(1, $this->documents());
    }

    public function testTheSyncCommandIssuesMissingDocumentsAndTheOvertimeInvoice(): void
    {
        // Confirmed, then closed with a paid overtime, without any webhook event.
        $reservation = $this->reservationEntity('pi_1');
        $reservation->confirmPayment();
        $reservation->complete($this->future(1, 13), 60, 600);
        $reservation->recordOvertimePayment('pi_overtime', PaymentStatus::SUCCEEDED);
        $this->em->flush();

        $tester = $this->runSync();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Issued 2 document(s)', $tester->getDisplay());
        [$booking, $overtime] = $this->documents();
        self::assertSame(InvoicePurpose::BOOKING, $booking->getPurpose());
        self::assertSame(InvoicePurpose::OVERTIME, $overtime->getPurpose());
        self::assertSame(600, $overtime->getAmountIncludingTaxCents());
        self::assertSame('pi_overtime', $overtime->getPaymentId());
        self::assertStringContainsString('Dépassement de 60 min', $overtime->getDescription());

        // Nothing more on the next run.
        self::assertStringContainsString('Issued 0 document(s)', $this->runSync()->getDisplay());
    }

    public function testTheSyncCommandRetriesTheEmailsThatFailed(): void
    {
        $id = $this->pendingReservation('pi_1');
        $this->paymentSucceeded('pi_1', $id);
        $this->em->getConnection()->executeStatement('UPDATE invoice SET emailed_at = NULL, issued_at = ?', [(new \DateTimeImmutable('-1 hour'))->format('Y-m-d H:i:s')]);

        self::assertStringContainsString('emailed 1 document(s)', $this->runSync()->getDisplay());
        self::assertCount(2, $this->invoiceEmails('invoice_issued'));
        self::assertStringContainsString('emailed 0 document(s)', $this->runSync()->getDisplay());
    }

    public function testTheCustomerListsReadsAndDownloadsItsDocuments(): void
    {
        $id = $this->pendingReservation('pi_1');
        $this->paymentSucceeded('pi_1', $id);
        $this->chargeRefunded('pi_1', 2400, 're_1');
        [$invoice, $creditNote] = $this->documents();
        $token = $this->tokenFor($this->customer);

        $list = $this->authedRequest('GET', '/api/invoices', $token);
        self::assertSame(Response::HTTP_OK, $list->getStatusCode());
        $items = $list->toArray()['member'];
        self::assertSame([$creditNote->getId(), $invoice->getId()], array_column($items, 'id'));
        self::assertSame([
            'id' => $creditNote->getId(),
            'type' => 'credit_note',
            'purpose' => 'booking',
            'number' => $creditNote->getNumber(),
            'reservationId' => $id,
            'reservationCode' => 'RES-'.$id,
            'creditedInvoiceNumber' => $invoice->getNumber(),
            'currency' => 'eur',
            'amountExcludingTaxCents' => 2000,
            'vatAmountCents' => 400,
            'amountIncludingTaxCents' => 2400,
            'vatRateBasisPoints' => 2000,
            'pdfUrl' => '/api/invoices/'.$creditNote->getId().'/pdf',
        ], array_intersect_key($items[0], array_flip(['id', 'type', 'purpose', 'number', 'reservationId', 'reservationCode', 'creditedInvoiceNumber', 'currency', 'amountExcludingTaxCents', 'vatAmountCents', 'amountIncludingTaxCents', 'vatRateBasisPoints', 'pdfUrl'])));

        $filtered = $this->authedRequest('GET', '/api/invoices?reservationId='.($id + 1), $token);
        self::assertSame([], $filtered->toArray()['member']);

        $one = $this->authedRequest('GET', '/api/invoices/'.$invoice->getId(), $token);
        self::assertSame($invoice->getNumber(), $one->toArray()['number']);

        $pdf = $this->client->request('GET', '/api/invoices/'.$invoice->getId().'/pdf', ['headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/pdf']]);
        self::assertSame(Response::HTTP_OK, $pdf->getStatusCode());
        self::assertSame('application/pdf', $pdf->getHeaders()['content-type'][0]);
        self::assertStringContainsString($invoice->getNumber().'.pdf', $pdf->getHeaders()['content-disposition'][0]);
        self::assertStringStartsWith('%PDF-', $pdf->getContent());
        self::assertStringContainsString('no-store', $pdf->getHeaders()['cache-control'][0]);

        // A client asking for anything (or JSON) gets the file too.
        foreach (['*/*', 'application/json'] as $accept) {
            $any = $this->client->request('GET', '/api/invoices/'.$invoice->getId().'/pdf', ['headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => $accept]]);
            self::assertSame('application/pdf', $any->getHeaders()['content-type'][0], $accept);
        }
    }

    public function testAnotherCustomerCannotReadTheDocuments(): void
    {
        $id = $this->pendingReservation('pi_1');
        $this->paymentSucceeded('pi_1', $id);
        $invoice = $this->documents()[0];
        $token = $this->tokenFor($this->createCustomer('other@test.com'));

        self::assertSame([], $this->authedRequest('GET', '/api/invoices', $token)->toArray()['member']);
        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', '/api/invoices/'.$invoice->getId(), $token)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', '/api/invoices/'.$invoice->getId().'/pdf', $token)->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('GET', '/api/invoices/'.$invoice->getId().'/pdf')->getStatusCode());
    }

    public function testTheReservationShowsItsAmountExcludingTaxAndItsVat(): void
    {
        $id = $this->pendingReservation('pi_1');

        $reservation = $this->authedRequest('GET', '/api/reservations/'.$id, $this->tokenFor($this->customer))->toArray();

        self::assertSame(2400, $reservation['plannedAmountCents']);
        self::assertSame(2000, $reservation['plannedAmountExcludingTaxCents']);
        self::assertSame(400, $reservation['plannedVatAmountCents']);
        self::assertSame(2000, $reservation['vatRateBasisPoints']);
    }

    public function testAnAnonymizedCustomerIsNotEmailed(): void
    {
        $id = $this->pendingReservation('pi_1');
        $this->customer->anonymize(new \DateTimeImmutable());
        $this->em->flush();

        $this->paymentSucceeded('pi_1', $id);

        $invoice = $this->documents()[0];
        self::assertNull($invoice->getEmailedAt());
        self::assertSame([], $this->invoiceEmails('invoice_issued'));
    }

    public function testBothEmailsRenderInEveryLanguage(): void
    {
        foreach (Customer::LOCALES as $i => $locale) {
            $customer = $this->em->find(Customer::class, $this->customer->getId());
            $customer->setLocale($locale);
            $this->em->flush();
            $id = $this->pendingReservation('pi_'.$locale, $i + 1);

            $this->paymentSucceeded('pi_'.$locale, $id);
            $this->chargeRefunded('pi_'.$locale, 2400, 're_'.$locale);

            foreach (['invoice_issued', 'credit_note_issued'] as $type) {
                $email = $this->invoiceEmail($type);
                self::assertSame($locale, $email->getLocale(), $type);
                foreach ([(string) $email->getSubject(), (string) $email->getHtmlBody(), (string) $email->getTextBody()] as $content) {
                    self::assertDoesNotMatchRegularExpression('/\b(invoice|invoice_issued|credit_note_issued|common)\.[a-z_]+\b/', $content, $locale.' '.$type);
                    self::assertDoesNotMatchRegularExpression('/%[a-z_]+%/', $content, $locale.' '.$type);
                }
                self::assertMatchesRegularExpression('/(FA|AV)-\d{4}-\d{6}/', (string) $email->getSubject(), $locale.' '.$type);
                $this->pdfAttachment($email);
            }
        }
    }

    // --- Helpers ---------------------------------------------------------------

    private function reservationEntity(string $paymentId, int $daysFromNow = 1): Reservation
    {
        $reservation = (new Reservation())
            ->setCustomer($this->em->find(Customer::class, $this->customer->getId()))
            ->setLocker($this->em->find(Locker::class, $this->locker->getId()))
            ->setStartsAt($this->future($daysFromNow, 10))
            ->setEndsAt($this->future($daysFromNow, 12))
            ->setPlannedAmountCents(2400);
        $reservation->recordPayment($paymentId, PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    private function pendingReservation(string $paymentId, int $daysFromNow = 1): int
    {
        return (int) $this->reservationEntity($paymentId, $daysFromNow)->getId();
    }

    private function reservation(int $id): Reservation
    {
        $this->em->clear();

        return $this->em->find(Reservation::class, $id);
    }

    private function paymentSucceeded(string $paymentId, int $reservationId, ?string $eventId = null): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->postStripeEvent('payment_intent.succeeded', [
            'id' => $paymentId,
            'object' => 'payment_intent',
            'status' => 'succeeded',
            'amount' => 2400,
            'amount_received' => 2400,
            'currency' => 'eur',
            'payment_method' => 'pm_card',
            'metadata' => ['flow' => 'initial', 'reservation_id' => (string) $reservationId],
        ], $eventId);
    }

    private function chargeRefunded(string $paymentId, int $amountRefunded, string $refundId): void
    {
        $response = $this->postStripeEvent('charge.refunded', [
            'id' => 'ch_1',
            'object' => 'charge',
            'payment_intent' => $paymentId,
            'amount_refunded' => $amountRefunded,
            'refunds' => ['data' => [['id' => $refundId, 'status' => 'succeeded']]],
        ]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    /**
     * @return list<Invoice>
     */
    private function documents(): array
    {
        $this->em->clear();

        return $this->em->getRepository(Invoice::class)->findBy([], ['id' => 'ASC']);
    }

    private function runSync(): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:invoices:sync'));
        $tester->execute([]);

        return $tester;
    }

    private function series(string $prefix): string
    {
        return $prefix.'-'.(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y');
    }

    /**
     * @return list<Email>
     */
    private function invoiceEmails(string $type): array
    {
        return array_values(array_filter($this->sentEmails('invoiced@test.com'), static fn (Email $email): bool => self::emailType($email) === $type));
    }

    private function invoiceEmail(string $type): Email
    {
        $emails = $this->invoiceEmails($type);
        self::assertNotEmpty($emails, 'No '.$type.' email sent.');

        return $emails[array_key_last($emails)];
    }

    private function pdfAttachment(Email $email): DataPart
    {
        $attachments = $email->getAttachments();
        self::assertCount(1, $attachments);
        self::assertSame('application/pdf', $attachments[0]->getMediaType().'/'.$attachments[0]->getMediaSubtype());

        return $attachments[0];
    }
}
