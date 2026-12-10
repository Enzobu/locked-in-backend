<?php

namespace App\Tests\Functional\Admin;

use App\Booking\Domain\Entity\Reservation;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invoices and credit notes in the admin API (#91): scope of each role, PDF,
 * new sending by email.
 */
final class AdminInvoiceApiTest extends AbstractAdminApiTestCase
{
    private Invoice $invoiceA;
    private Invoice $invoiceB;
    private Invoice $creditNoteA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pay($this->reservationA, 'pi_a');
        $this->pay($this->reservationB, 'pi_b');
        $this->sync();
        // A is then cancelled and refunded: credit note.
        $this->reservationA->cancel(new \DateTimeImmutable());
        $this->reservationA->recordRefund(RefundStatus::SUCCEEDED, 're_a', 2400);
        $this->em->flush();
        $this->sync();

        $this->em->clear();
        [$this->invoiceA, $this->invoiceB, $this->creditNoteA] = $this->em->getRepository(Invoice::class)->findBy([], ['id' => 'ASC']);
    }

    public function testAccessRules(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'GET', '/api/admin/invoices')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/invoices')->getStatusCode());

        self::assertSame([$this->creditNoteA->getId(), $this->invoiceA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/invoices')));
        self::assertSame([$this->invoiceB->getId()], self::ids($this->as($this->operatorB, 'GET', '/api/admin/invoices')));
        self::assertCount(3, self::ids($this->as($this->admin, 'GET', '/api/admin/invoices')));

        $id = $this->invoiceA->getId();
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'GET', '/api/admin/invoices/'.$id)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'GET', '/api/admin/invoices/'.$id.'/pdf')->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'POST', '/api/admin/invoices/'.$id.'/send')->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->as($this->operatorA, 'GET', '/api/admin/invoices/'.$id)->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'GET', '/api/admin/invoices/'.$id)->getStatusCode());
    }

    public function testFilters(): void
    {
        $companyB = (string) $this->companyB->getId();
        self::assertSame([$this->invoiceB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/invoices?companyId='.$companyB)));
        self::assertSame([$this->creditNoteA->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/invoices?type=credit_note')));
        self::assertSame(
            [$this->creditNoteA->getId(), $this->invoiceA->getId()],
            self::ids($this->as($this->admin, 'GET', '/api/admin/invoices?reservationId='.$this->reservationA->getId())),
        );
    }

    public function testDetail(): void
    {
        $document = $this->as($this->admin, 'GET', '/api/admin/invoices/'.$this->creditNoteA->getId())->toArray();

        self::assertSame('credit_note', $document['type']);
        self::assertSame($this->invoiceA->getNumber(), $document['creditedInvoiceNumber']);
        self::assertSame(['id' => $this->customerA->getId(), 'email' => 'customer-a@test.com', 'anonymized' => false], array_intersect_key($document['customer'], array_flip(['id', 'email', 'anonymized'])));
        self::assertSame($this->companyA->getId(), $document['company']['id']);
        self::assertSame('pi_a', $document['paymentId']);
        self::assertSame('re_a', $document['refundId']);
        self::assertNotNull($document['emailedAt']);
        self::assertSame('/api/admin/invoices/'.$this->creditNoteA->getId().'/pdf', $document['pdfUrl']);
    }

    public function testPdf(): void
    {
        $response = $this->client->request('GET', '/api/admin/invoices/'.$this->invoiceA->getId().'/pdf', [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($this->operatorA), 'Accept' => 'application/pdf'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('application/pdf', $response->getHeaders()['content-type'][0]);
        self::assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function testSendAgain(): void
    {
        $before = \count($this->sentEmails('customer-b@test.com'));

        $response = $this->as($this->operatorB, 'POST', '/api/admin/invoices/'.$this->invoiceB->getId().'/send');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame($this->invoiceB->getNumber(), $response->toArray()['number']);
        $emails = $this->sentEmails('customer-b@test.com');
        self::assertCount($before + 1, $emails);
        self::assertSame('invoice_issued', self::emailType($emails[array_key_last($emails)]));
    }

    public function testAnAnonymizedCustomerCannotBeEmailed(): void
    {
        $customer = $this->em->find($this->customerB::class, $this->customerB->getId());
        $customer->anonymize(new \DateTimeImmutable());
        $this->em->flush();

        $response = $this->as($this->admin, 'POST', '/api/admin/invoices/'.$this->invoiceB->getId().'/send');

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertTrue($this->as($this->admin, 'GET', '/api/admin/invoices/'.$this->invoiceB->getId())->toArray()['customer']['anonymized']);
    }

    private function sync(): void
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:invoices:sync'));
        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    private function pay(Reservation $reservation, string $paymentId): void
    {
        $reservation->recordPayment($paymentId, PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $this->em->flush();
    }
}
