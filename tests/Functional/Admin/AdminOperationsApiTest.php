<?php

namespace App\Tests\Functional\Admin;

use App\Device\Domain\Enum\LockerEventType;
use App\Device\Domain\Enum\LockerActionType;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin API read models built on Booking and Device (#108): reservations of a
 * locker, locker actions and events, dashboard. Scoped by company (#61).
 */
final class AdminOperationsApiTest extends AbstractAdminApiTestCase
{
    // --- Reservations -----------------------------------------------------

    public function testReservationsRequireABackOfficeToken(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'GET', '/api/admin/reservations')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/reservations')->getStatusCode());
    }

    public function testOperatorOnlySeesTheReservationsOfItsLockers(): void
    {
        self::assertSame([$this->reservationA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations')));
        // asking for a locker of another company returns nothing
        self::assertSame([], self::ids($this->as($this->operatorA, 'GET', '/api/admin/reservations?lockerId='.$this->lockerB->getId())));

        $detail = $this->as($this->operatorA, 'GET', '/api/admin/reservations/'.$this->reservationA->getId());
        self::assertSame(Response::HTTP_OK, $detail->getStatusCode());
        self::assertSame('customer-a@test.com', $detail->toArray()['customer']['email']);
        self::assertSame($this->lockerA->getId(), $detail->toArray()['locker']['id']);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/reservations/'.$this->reservationB->getId())->getStatusCode());
    }

    public function testTheDisputeAndThePaymentConsentAreShown(): void
    {
        $detail = $this->as($this->operatorA, 'GET', '/api/admin/reservations/'.$this->reservationA->getId())->toArray();
        self::assertSame('none', $detail['disputeStatus']);
        self::assertNull($detail['disputeId']);
        self::assertNull($detail['offSessionConsentAt']);

        $this->reservationA->recordDispute(DisputeStatus::NEEDS_RESPONSE, 'dp_1');
        $this->reservationA->recordOffSessionConsent(new \DateTimeImmutable('2026-12-01 09:00'), '2026-12-11');
        $this->em->flush();

        $detail = $this->as($this->operatorA, 'GET', '/api/admin/reservations/'.$this->reservationA->getId())->toArray();
        self::assertSame('needs_response', $detail['disputeStatus']);
        self::assertSame('dp_1', $detail['disputeId']);
        self::assertNotNull($detail['offSessionConsentAt']);
    }

    public function testAdminSeesEveryReservation(): void
    {
        self::assertCount(2, self::ids($this->as($this->admin, 'GET', '/api/admin/reservations')));
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'GET', '/api/admin/reservations/'.$this->reservationB->getId())->getStatusCode());
    }

    public function testReservationsOfALockerAreSplitByPeriod(): void
    {
        $now = new \DateTimeImmutable();
        $current = $this->reserve($this->customerA, $this->lockerA, $now->modify('-1 hour'), $now->modify('+1 hour'));
        $past = $this->reserve($this->customerA, $this->lockerA, $now->modify('-3 days'), $now->modify('-3 days +2 hours'));
        $older = $this->reserve($this->customerA, $this->lockerA, $now->modify('-5 days'), $now->modify('-5 days +2 hours'));
        $later = $this->reserve($this->customerA, $this->lockerA, $this->future(5), $this->future(5, 12));
        $url = '/api/admin/reservations?lockerId='.$this->lockerA->getId().'&period=';

        self::assertSame([$current->getId()], self::ids($this->as($this->operatorA, 'GET', $url.'current')));
        self::assertSame([$this->reservationA->getId(), $later->getId()], self::ids($this->as($this->operatorA, 'GET', $url.'upcoming')));
        self::assertSame([$past->getId(), $older->getId()], self::ids($this->as($this->operatorA, 'GET', $url.'past')));
        self::assertSame(5, $this->as($this->operatorA, 'GET', '/api/admin/reservations?lockerId='.$this->lockerA->getId())->toArray()['totalItems']);
    }

    public function testCollectionsArePaginated(): void
    {
        for ($i = 0; $i < 31; ++$i) {
            $this->reserve($this->customerA, $this->lockerA, $this->future(10 + $i), $this->future(10 + $i, 12));
        }

        $page1 = $this->as($this->operatorA, 'GET', '/api/admin/reservations')->toArray();
        self::assertSame(32, $page1['totalItems']);
        self::assertCount(30, $page1['member']);
        self::assertCount(2, $this->as($this->operatorA, 'GET', '/api/admin/reservations?page=2')->toArray()['member']);
    }

    // --- Locker actions and events -----------------------------------------

    public function testOperatorOnlySeesTheActivityOfItsLockers(): void
    {
        [$actionA, $eventA] = $this->activity($this->lockerA);
        [$actionB, $eventB] = $this->activity($this->lockerB);

        self::assertSame([$actionA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/locker-actions')));
        self::assertSame([$eventA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/locker-events')));
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/locker-actions/'.$actionB->getId())->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/locker-events/'.$eventB->getId())->getStatusCode());

        $action = $this->as($this->operatorA, 'GET', '/api/admin/locker-actions/'.$actionA->getId())->toArray();
        self::assertSame('success', $action['status']);
        self::assertSame('customer', $action['requestedBy']['type']);
        self::assertSame('customer-a@test.com', $action['requestedBy']['email']);
        self::assertArrayNotHasKey('password', $action['requestedBy']);

        self::assertCount(2, self::ids($this->as($this->admin, 'GET', '/api/admin/locker-actions')));
        self::assertSame([$eventB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/locker-events?lockerId='.$this->lockerB->getId())));
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/locker-actions')->getStatusCode());
    }

    // --- Dashboard --------------------------------------------------------

    public function testDashboardRequiresABackOfficeToken(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'GET', '/api/admin/dashboard')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/dashboard')->getStatusCode());
    }

    public function testOperatorDashboardOnlyCountsItsCompany(): void
    {
        $this->reservationA->recordPayment('pi_a', PaymentStatus::SUCCEEDED);
        $this->reservationA->confirmPayment();
        $this->reservationB->recordPayment('pi_b', PaymentStatus::SUCCEEDED);
        $this->reservationB->confirmPayment();
        $this->em->flush();
        $this->activity($this->lockerA);
        $this->activity($this->lockerB);

        $dashboard = $this->as($this->operatorA, 'GET', '/api/admin/dashboard');
        self::assertSame(Response::HTTP_OK, $dashboard->getStatusCode());
        $body = $dashboard->toArray();

        self::assertSame(1, $body['lockers']['total']);
        self::assertSame(0, $body['lockers']['outOfOrder']);
        self::assertSame(1, $body['lockerBayCount']);
        self::assertSame(1, $body['customerCount']);
        self::assertSame(1, $body['reservations']['total']);
        self::assertSame(1, $body['reservations']['confirmed']);
        self::assertSame([$this->reservationA->getId()], array_column($body['upcomingReservations'], 'id'));
        self::assertSame('customer-a@test.com', $body['upcomingReservations'][0]['customer']['email']);
        self::assertSame([], $body['lockerAlerts']);
        self::assertCount(1, $body['recentActions']);
        self::assertCount(1, $body['recentEvents']);
        self::assertSame($this->lockerA->getId(), $body['recentEvents'][0]['locker']['id']);
    }

    public function testAdminDashboardCoversThePlatform(): void
    {
        $body = $this->as($this->admin, 'GET', '/api/admin/dashboard')->toArray();

        self::assertSame(2, $body['lockers']['total']);
        self::assertSame(1, $body['lockers']['outOfOrder']);
        self::assertSame(2, $body['lockerBayCount']);
        self::assertSame(2, $body['customerCount']);
        self::assertSame(2, $body['reservations']['total']);
        self::assertSame(0, $body['occupancyRate']);
        self::assertSame([$this->lockerB->getId()], array_map(static fn (array $alert) => $alert['locker']['id'], $body['lockerAlerts']));
    }

    /**
     * @return array{LockerAction, LockerEvent}
     */
    private function activity(Locker $locker): array
    {
        $customer = $locker === $this->lockerA ? $this->customerA : $this->customerB;
        $action = (new LockerAction())
            ->setLocker($locker)
            ->setType(LockerActionType::OPEN)
            ->setStatus(LockerActionStatus::SUCCESS)
            ->setRequestedByCustomer($customer);
        $event = (new LockerEvent())
            ->setLocker($locker)
            ->setType(LockerEventType::DOOR_OPENED)
            ->setPayload(['source' => 'test']);
        $this->em->persist($action);
        $this->em->persist($event);
        $this->em->flush();

        return [$action, $event];
    }
}
