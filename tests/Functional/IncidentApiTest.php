<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Functional\Admin\AbstractAdminApiTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A locker that does not open (#99): the customer reports it, retries, gets
 * another locker or a refund on their own when the failure is confirmed, or
 * waits for the support, who handles the incidents of their company.
 */
final class IncidentApiTest extends AbstractAdminApiTestCase
{
    use ReservationFactory;

    private InMemoryPaymentGateway $gateway;
    private Reservation $current;
    private Locker $spare;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = $this->useInMemoryPaymentGateway();
        $this->current = $this->createReservation($this->customerA, $this->lockerA, 'confirmed', '-5 minutes', '+2 hours');
        $this->spare = (new Locker())
            ->setNumber(99)
            ->setPriceCents(1200)
            ->setSpecification($this->lockerA->getSpecification())
            ->setLockerBay($this->lockerA->getLockerBay())
            ->setStatus(LockerStatus::AVAILABLE);
        $this->em->persist($this->spare);
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $json
     */
    private function customerPost(string $url, array $json, ?Customer $customer = null): ResponseInterface
    {
        return $this->authedRequest('POST', $url, $this->tokenFor($customer ?? $this->customerA), $json);
    }

    private function reportOn(Reservation $reservation, string $type = 'locker_wont_open'): ResponseInterface
    {
        return $this->customerPost('/api/reservations/'.$reservation->getId().'/incidents', ['type' => $type, 'description' => 'Nothing happens']);
    }

    private function reload(Reservation $reservation): Reservation
    {
        $this->em->clear();
        $fresh = $this->em->find(Reservation::class, $reservation->getId());
        self::assertNotNull($fresh);

        return $fresh;
    }

    // --- Customer -------------------------------------------------------------

    public function testTheCustomerReportsAndTheSupportIsAlerted(): void
    {
        $response = $this->reportOn($this->current);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode(), $response->getContent(false));
        $incident = $response->toArray();
        self::assertSame('open', $incident['status']);
        self::assertSame($this->current->getPublicCode(), $incident['reservationCode']);
        // The locker has no wired door: the platform confirms it cannot open.
        self::assertTrue($incident['fallbackAvailable']);
        self::assertSame('incident_reported', self::emailType($this->lastEmailTo('operator-a@test.com')));
        self::assertSame('incident_reported', self::emailType($this->lastEmailTo('support@locked-in.local')));
        self::assertSame([], $this->sentEmails('operator-b@test.com'));

        // Reporting it again returns the same incident.
        $again = $this->reportOn($this->current);
        self::assertSame(Response::HTTP_OK, $again->getStatusCode());
        self::assertSame($incident['id'], $again->toArray()['id']);

        $mine = $this->authedRequest('GET', '/api/incidents', $this->tokenFor($this->customerA))->toArray();
        self::assertSame([$incident['id']], array_column($mine['member'], 'id'));
        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', '/api/incidents/'.$incident['id'], $this->tokenFor($this->customerB))->getStatusCode());
    }

    public function testOnlyTheOwnerOfAPaidReservationCanReport(): void
    {
        self::assertSame(Response::HTTP_NOT_FOUND, $this->customerPost('/api/reservations/'.$this->current->getId().'/incidents', ['type' => 'other'], $this->customerB)->getStatusCode());
        // reservationA is still waiting for its payment.
        self::assertSame(Response::HTTP_CONFLICT, $this->reportOn($this->reservationA)->getStatusCode());
        $unknownType = $this->customerPost('/api/reservations/'.$this->current->getId().'/incidents', ['type' => 'fire']);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $unknownType->getStatusCode());
        self::assertSame(['type'], array_column($unknownType->toArray(false)['violations'], 'propertyPath'));
    }

    public function testTheCustomerMovesToAnotherLocker(): void
    {
        $incident = $this->reportOn($this->current)->toArray();

        $response = $this->customerPost('/api/incidents/'.$incident['id'].'/fallback', ['action' => 'reassign']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        self::assertSame('resolved', $response->toArray()['status']);
        self::assertSame('reassigned', $response->toArray()['resolution']);
        self::assertSame($this->spare->getId(), $this->reload($this->current)->getLocker()?->getId());

        // The customer's reservation now shows the new locker.
        $reservation = $this->authedRequest('GET', '/api/reservations/'.$this->current->getId(), $this->tokenFor($this->customerA))->toArray();
        self::assertSame(99, $reservation['locker']['number']);
    }

    public function testTheCustomerGetsAFullRefund(): void
    {
        $incident = $this->reportOn($this->current)->toArray();

        $response = $this->customerPost('/api/incidents/'.$incident['id'].'/fallback', ['action' => 'refund']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        $reservation = $this->reload($this->current);
        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(2400, $reservation->getRefundAmountCents());
    }

    public function testNoFallbackWhenTheFailureIsNotConfirmed(): void
    {
        $this->wireLocker($this->lockerA);
        $incident = $this->reportOn($this->current)->toArray();
        self::assertFalse($incident['fallbackAvailable']);

        $response = $this->customerPost('/api/incidents/'.$incident['id'].'/fallback', ['action' => 'refund']);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame(ReservationStatus::CONFIRMED, $this->reload($this->current)->getStatus());
    }

    public function testTheSupportContactIsPublic(): void
    {
        $response = $this->client->request('GET', '/api/support', ['headers' => ['Accept' => 'application/json']]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('support@locked-in.local', $response->toArray()['email']);
    }

    // --- Back office ----------------------------------------------------------

    public function testTheSupportAcknowledgesAndResolvesTheIncidentsOfItsCompany(): void
    {
        $this->wireLocker($this->lockerA);
        $incident = $this->reportOn($this->current)->toArray();
        $url = '/api/admin/incidents/'.$incident['id'];

        self::assertSame([$incident['id']], self::ids($this->as($this->operatorA, 'GET', '/api/admin/incidents?status=open')));
        self::assertSame([], self::ids($this->as($this->operatorB, 'GET', '/api/admin/incidents')));
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'GET', $url)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'POST', $url.'/acknowledge')->getStatusCode());

        $detail = $this->as($this->operatorA, 'GET', $url)->toArray();
        self::assertSame('customer-a@test.com', $detail['customer']['email']);
        self::assertFalse($detail['diagnostics']['failureConfirmed']);

        $acknowledged = $this->as($this->operatorA, 'POST', $url.'/acknowledge');
        self::assertSame(Response::HTTP_OK, $acknowledged->getStatusCode(), $acknowledged->getContent(false));
        self::assertSame('acknowledged', $acknowledged->toArray()['status']);
        self::assertSame('operator-a@test.com', $acknowledged->toArray()['acknowledgedBy']['email']);

        // Another company's locker is unknown.
        self::assertSame(422, $this->as($this->operatorA, 'POST', $url.'/resolve', ['resolution' => 'reassigned', 'lockerId' => $this->lockerB->getId()])->getStatusCode());
        self::assertSame(422, $this->as($this->operatorA, 'POST', $url.'/resolve', ['resolution' => 'extended'])->getStatusCode());

        $resolved = $this->as($this->operatorA, 'POST', $url.'/resolve', ['resolution' => 'reassigned', 'lockerId' => $this->spare->getId(), 'note' => 'Moved to 99']);
        self::assertSame(Response::HTTP_OK, $resolved->getStatusCode(), $resolved->getContent(false));
        self::assertSame('resolved', $resolved->toArray()['status']);
        self::assertSame($this->spare->getId(), $this->reload($this->current)->getLocker()?->getId());
        self::assertSame('incident_resolved', self::emailType($this->lastEmailTo('customer-a@test.com')));

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->operatorA, 'POST', $url.'/resolve', ['resolution' => 'no_action', 'note' => 'Again'])->getStatusCode());

        $timeline = $this->as($this->operatorA, 'GET', '/api/admin/reservations/'.$this->current->getId().'/timeline')->toArray()['entries'];
        $audit = array_column(array_filter($timeline, static fn (array $entry) => $entry['source'] === 'audit'), 'event');
        self::assertSame(['incident_reported', 'incident_acknowledged', 'locker_reassigned', 'incident_resolved'], array_values($audit));
    }

    public function testTheSupportRefundsPartOfAnActiveReservation(): void
    {
        $active = $this->createReservation($this->customerA, $this->lockerA, 'active', '-1 hour', '+1 hour');
        $incident = $this->reportOn($active, 'door_wont_close')->toArray();

        $response = $this->as($this->operatorA, 'POST', '/api/admin/incidents/'.$incident['id'].'/resolve', ['resolution' => 'refunded', 'refundAmountCents' => 800, 'note' => 'Sorry']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        $active = $this->reload($active);
        self::assertSame(ReservationStatus::ACTIVE, $active->getStatus());
        self::assertSame(800, $active->getRefundAmountCents());
    }
}
