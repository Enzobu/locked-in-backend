<?php

namespace App\Tests\Functional\Admin;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Functional\ReservationFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reservation management in the back office (#88): search, cancellation,
 * refunds, manual closing, overtime reminder, audit trail and CSV export,
 * always scoped by company.
 */
final class AdminReservationManagementTest extends AbstractAdminApiTestCase
{
    use ReservationFactory;

    private InMemoryPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = $this->useInMemoryPaymentGateway();
    }

    private function url(Reservation $reservation, string $suffix = ''): string
    {
        return '/api/admin/reservations/'.$reservation->getId().$suffix;
    }

    private function reload(Reservation $reservation): Reservation
    {
        $this->em->clear();
        $fresh = $this->em->find(Reservation::class, $reservation->getId());
        self::assertNotNull($fresh);

        return $fresh;
    }

    /**
     * @return list<string>
     */
    private function auditEvents(Reservation $reservation): array
    {
        $entries = $this->as($this->operatorA, 'GET', $this->url($reservation, '/timeline'))->toArray()['entries'];

        return array_values(array_map(static fn (array $entry) => $entry['event'], array_filter($entries, static fn (array $entry) => $entry['source'] === 'audit')));
    }

    // --- Search -------------------------------------------------------------

    public function testTheListIsFilteredBySearchStatusAndCompany(): void
    {
        $paid = $this->createReservation($this->customerA, $this->lockerA, 'confirmed', '+5 days', '+5 days 2 hours');

        self::assertSame([$this->reservationA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?status=pending')));
        self::assertSame([$paid->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?status=confirmed')));
        self::assertCount(2, self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?status=pending,confirmed')));
        self::assertCount(2, self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?q=customer-a')));
        self::assertSame([$paid->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?q='.$paid->getPublicCode())));
        // The customer of company B is not found by an operator of company A.
        self::assertSame([], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?q=customer-b')));
        self::assertSame([], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?companyId='.$this->companyB->getId())));
        self::assertSame([$this->reservationB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/reservations?companyId='.$this->companyB->getId())));
    }

    public function testTheDetailShowsTheRefundableAmountAndTheCompany(): void
    {
        $paid = $this->createReservation($this->customerA, $this->lockerA, 'confirmed', '+5 days', '+5 days 2 hours');

        $detail = $this->as($this->operatorA, 'GET', $this->url($paid))->toArray();

        self::assertSame($paid->getPublicCode(), $detail['publicCode']);
        self::assertSame($this->companyA->getId(), $detail['company']['id']);
        self::assertSame(2400, $detail['refundableAmountCents']);
        self::assertSame(0, $detail['refundAmountCents']);
        self::assertFalse($detail['overtimeOutstanding']);
    }

    // --- Cancellation -------------------------------------------------------

    public function testTheOperatorCancelsWithAPartialRefund(): void
    {
        $paid = $this->createReservation($this->customerA, $this->lockerA, 'confirmed', '+5 days', '+5 days 2 hours');

        $response = $this->as($this->operatorA, 'POST', $this->url($paid, '/cancel'), ['reason' => 'Bay closed for works', 'refund' => 'partial', 'refundAmountCents' => 1000]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        self::assertSame('cancelled', $response->toArray()['status']);
        $paid = $this->reload($paid);
        self::assertSame(ReservationStatus::CANCELLED, $paid->getStatus());
        self::assertSame(1000, $paid->getRefundAmountCents());
        self::assertSame(1000, $this->gateway->refundRequests[0]['amountCents']);
        self::assertSame(['cancelled'], $this->auditEvents($paid));
        self::assertSame('reservation_cancelled', self::emailType($this->lastEmailTo('customer-a@test.com')));

        $timeline = $this->as($this->operatorA, 'GET', $this->url($paid, '/timeline'))->toArray()['entries'];
        $audit = array_values(array_filter($timeline, static fn (array $entry) => $entry['source'] === 'audit'))[0];
        self::assertSame('operator-a@test.com', $audit['actorEmail']);
        self::assertSame('back_office', $audit['actorType']);
        self::assertSame('Bay closed for works', $audit['reason']);
        self::assertSame('partial', $audit['details']['refundMode']);
    }

    public function testACancellationNeedsAReasonAndAValidRefund(): void
    {
        $paid = $this->createReservation($this->customerA, $this->lockerA, 'confirmed', '+5 days', '+5 days 2 hours');

        self::assertSame(422, $this->as($this->operatorA, 'POST', $this->url($paid, '/cancel'), ['refund' => 'full'])->getStatusCode());
        self::assertSame(422, $this->as($this->operatorA, 'POST', $this->url($paid, '/cancel'), ['reason' => 'Works', 'refund' => 'partial'])->getStatusCode());
        self::assertSame(422, $this->as($this->operatorA, 'POST', $this->url($paid, '/cancel'), ['reason' => 'Works', 'refund' => 'partial', 'refundAmountCents' => 5000])->getStatusCode());
        self::assertSame(400, $this->as($this->operatorA, 'POST', $this->url($paid, '/cancel'), ['reason' => 'Works', 'force' => true])->getStatusCode());
        self::assertSame(ReservationStatus::CONFIRMED, $this->reload($paid)->getStatus());
    }

    public function testAnActiveReservationIsClosedNotCancelled(): void
    {
        $active = $this->createReservation($this->customerA, $this->lockerA, 'active');

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->operatorA, 'POST', $this->url($active, '/cancel'), ['reason' => 'Works'])->getStatusCode());
    }

    public function testAnOperatorCannotActOnAnotherCompany(): void
    {
        $paid = $this->createReservation($this->customerB, $this->lockerB, 'confirmed', '+5 days', '+5 days 2 hours');

        foreach (['/cancel' => ['reason' => 'Works'], '/refund' => ['reason' => 'Gesture'], '/close' => ['reason' => 'Stuck'], '/overtime-reminder' => [], '/timeline' => null] as $suffix => $body) {
            $response = $body === null ? $this->as($this->operatorA, 'GET', $this->url($paid, $suffix)) : $this->as($this->operatorA, 'POST', $this->url($paid, $suffix), $body);
            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode(), $suffix);
        }
        self::assertSame(ReservationStatus::CONFIRMED, $this->reload($paid)->getStatus());
        self::assertSame([], $this->gateway->refundRequests);
    }

    // --- Refund -------------------------------------------------------------

    public function testRefundsAddUpToThePaidAmount(): void
    {
        $done = $this->createReservation($this->customerA, $this->lockerA, 'completed', '-3 hours', '-1 hour');

        $first = $this->as($this->operatorA, 'POST', $this->url($done, '/refund'), ['reason' => 'Commercial gesture', 'amountCents' => 400]);
        self::assertSame(Response::HTTP_OK, $first->getStatusCode(), $first->getContent(false));
        self::assertSame(400, $first->toArray()['refundAmountCents']);
        self::assertSame(2000, $first->toArray()['refundableAmountCents']);

        $tooMuch = $this->as($this->operatorA, 'POST', $this->url($done, '/refund'), ['reason' => 'Again', 'amountCents' => 2001]);
        self::assertSame(422, $tooMuch->getStatusCode());

        $rest = $this->as($this->operatorA, 'POST', $this->url($done, '/refund'), ['reason' => 'The rest']);
        self::assertSame(Response::HTTP_OK, $rest->getStatusCode());
        self::assertSame(2400, $rest->toArray()['refundAmountCents']);
        // Each refund has its own idempotency key.
        self::assertSame(['refund-'.$done->getId(), 'refund-'.$done->getId().'-2'], array_column($this->gateway->refundRequests, 'idempotencyKey'));

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->operatorA, 'POST', $this->url($done, '/refund'), ['reason' => 'Nothing left'])->getStatusCode());
        self::assertSame(['refunded', 'refunded'], $this->auditEvents($done));
        self::assertSame('reservation_refunded', self::emailType($this->lastEmailTo('customer-a@test.com')));
    }

    public function testARefundRefusedByTheProviderIsReported(): void
    {
        $done = $this->createReservation($this->customerA, $this->lockerA, 'completed', '-3 hours', '-1 hour');
        $this->gateway->failing = true;
        $this->gateway->unavailable = true;

        $response = $this->as($this->operatorA, 'POST', $this->url($done, '/refund'), ['reason' => 'Gesture']);

        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
        self::assertSame(RefundStatus::FAILED, $this->reload($done)->getRefundStatus());
        self::assertSame(0, $this->reload($done)->getRefundAmountCents());
    }

    // --- Close and overtime -------------------------------------------------

    public function testTheOperatorClosesAReservationAndWaivesTheOvertime(): void
    {
        $late = $this->createReservation($this->customerA, $this->lockerA, 'active', '-3 hours', '-1 hour');

        $response = $this->as($this->operatorA, 'POST', $this->url($late, '/close'), ['reason' => 'Customer called, door stuck', 'waiveOvertime' => true]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        $late = $this->reload($late);
        self::assertSame(ReservationStatus::COMPLETED, $late->getStatus());
        self::assertSame(0, $late->getOvertimeAmountCents());
        self::assertSame(['closed'], $this->auditEvents($late));
        self::assertSame([], $this->gateway->callsTo('chargeOffSession'));
    }

    public function testTheOvertimeReminderRetriesTheChargeWhenTheCustomerConsented(): void
    {
        $done = $this->createReservation($this->customerA, $this->lockerA, 'completed', '-3 hours', '-1 hour');
        // Hand-built outstanding overtime.
        $this->em->getConnection()->executeStatement(
            'UPDATE reservation SET overtime_minutes = 30, overtime_amount_cents = 600, overtime_payment_status = :status WHERE id = :id',
            ['status' => PaymentStatus::FAILED->value, 'id' => $done->getId()],
        );
        $this->em->clear();

        $response = $this->as($this->operatorA, 'POST', $this->url($done, '/overtime-reminder'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        self::assertCount(1, $this->gateway->callsTo('chargeOffSession'));
        self::assertFalse($this->reload($done)->hasOutstandingOvertime());
        self::assertSame(['overtime_charge_retried'], $this->auditEvents($done));

        // Nothing left to remind.
        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->operatorA, 'POST', $this->url($done, '/overtime-reminder'))->getStatusCode());
    }

    // --- Timeline and export ------------------------------------------------

    public function testTheTimelineListsTheIncidents(): void
    {
        $paid = $this->createReservation($this->customerA, $this->lockerA);
        $incident = new Incident($paid, IncidentType::LOCKER_DAMAGED, 'Scratched', [], new \DateTimeImmutable());
        $this->em->persist($incident);
        $this->em->flush();

        $events = array_map(static fn (array $entry) => $entry['source'].':'.$entry['event'], $this->as($this->operatorA, 'GET', $this->url($paid, '/timeline'))->toArray()['entries']);

        self::assertContains('reservation:created', $events);
        self::assertContains('incident:reported', $events);
    }

    public function testTheExportIsACsvOfTheFilteredReservations(): void
    {
        $paid = $this->createReservation($this->customerA, $this->lockerA, 'confirmed', '+5 days', '+5 days 2 hours');

        $response = $this->client->request('GET', '/api/admin/reservations/export?status=confirmed', [
            'headers' => ['Accept' => 'text/csv', 'Authorization' => 'Bearer '.$this->tokenFor($this->operatorA)],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        self::assertStringStartsWith('text/csv', $response->getHeaders()['content-type'][0]);
        $lines = array_values(array_filter(explode("\n", $response->getContent())));
        self::assertCount(2, $lines);
        self::assertStringStartsWith('id,publicCode,status', $lines[0]);
        self::assertStringStartsWith($paid->getId().','.$paid->getPublicCode().',confirmed', $lines[1]);
        self::assertStringNotContainsString('customer-b@test.com', $response->getContent());
    }
}
