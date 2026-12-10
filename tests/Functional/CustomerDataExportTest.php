<?php

namespace App\Tests\Functional;

use App\Device\Domain\Enum\LockerActionType;
use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerAction;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/customers/me/export: personal data export (#66).
 */
final class CustomerDataExportTest extends AbstractApiTestCase
{
    private function reservationFor(Customer $customer, Locker $locker): Reservation
    {
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt($this->future(-2, 10))
            ->setEndsAt($this->future(-2, 12))
            ->setPlannedAmountCents(2400);
        $reservation->recordOffSessionConsent(new \DateTimeImmutable('2026-12-01 09:00'), '2026-12-11');
        $reservation->recordPayment('pi_'.$customer->getId(), PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    public function testExportsTheCustomersOwnData(): void
    {
        $me = $this->createCustomer('me@test.com', 'password');
        $me->setStripeCustomerId('cus_me');
        $me->setPhone('+33612345678');
        $me->addAddress((new Address())->setNumber('3')->setStreet('Rue Privée')->setCity('Lyon')->setCountry('FR'));
        $other = $this->createCustomer('other@test.com', 'password');
        $locker = $this->createLocker();
        $mine = $this->reservationFor($me, $locker);
        $this->reservationFor($other, $locker);
        $action = (new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN)->setRequestedByCustomer($me)->setReservation($mine);
        $this->em->persist($action);
        $this->em->persist((new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN)->setRequestedByCustomer($other));
        $this->em->flush();

        $response = $this->client->request('GET', '/api/customers/me/export', [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($me), 'Accept' => 'application/json'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);
        $data = $response->toArray();

        self::assertSame(['exportedAt', 'customer', 'reservations', 'lockerActions', 'legalAcceptances'], array_keys($data));
        self::assertSame(
            ['id', 'email', 'pendingEmail', 'phone', 'firstname', 'lastname', 'birthDate', 'createdAt', 'updatedAt', 'addresses', 'paymentProviderCustomerId'],
            array_keys($data['customer']),
        );
        self::assertSame('+33612345678', $data['customer']['phone']);
        self::assertSame($me->getId(), $data['customer']['id']);
        self::assertSame('me@test.com', $data['customer']['email']);
        self::assertSame('cus_me', $data['customer']['paymentProviderCustomerId']);
        self::assertSame('Rue Privée', $data['customer']['addresses'][0]['street']);

        self::assertCount(1, $data['reservations']);
        self::assertSame([
            'id', 'lockerId', 'startsAt', 'endsAt', 'status', 'plannedAmountCents', 'currency',
            'paymentId', 'paymentStatus', 'actualEndsAt', 'overtimeMinutes', 'overtimeAmountCents',
            'overtimePaymentId', 'overtimePaymentStatus', 'cancelledAt', 'refundId', 'refundStatus',
            'offSessionConsentAt', 'offSessionConsentTermsVersion', 'disputeStatus', 'createdAt', 'updatedAt',
        ], array_keys($data['reservations'][0]));
        self::assertSame($mine->getId(), $data['reservations'][0]['id']);
        self::assertSame($locker->getId(), $data['reservations'][0]['lockerId']);
        self::assertSame('confirmed', $data['reservations'][0]['status']);
        self::assertSame('pi_'.$me->getId(), $data['reservations'][0]['paymentId']);
        self::assertSame('2026-12-11', $data['reservations'][0]['offSessionConsentTermsVersion']);
        self::assertNotNull($data['reservations'][0]['offSessionConsentAt']);
        self::assertSame('none', $data['reservations'][0]['disputeStatus']);

        // #92: every accepted version of the legal documents, the customer's only.
        $versions = $this->currentLegalVersions();
        self::assertCount(count($versions), $data['legalAcceptances']);
        foreach ($data['legalAcceptances'] as $acceptance) {
            self::assertSame(['document', 'version', 'acceptedAt'], array_keys($acceptance));
            self::assertSame($versions[$acceptance['document']], $acceptance['version']);
        }

        self::assertCount(1, $data['lockerActions']);
        self::assertSame(
            ['id' => $action->getId(), 'lockerId' => $locker->getId(), 'reservationId' => $mine->getId(), 'type' => 'open', 'status' => 'pending'],
            array_intersect_key($data['lockerActions'][0], array_flip(['id', 'lockerId', 'reservationId', 'type', 'status'])),
        );

        $raw = $response->getContent();
        self::assertStringNotContainsString((string) $me->getPassword(), $raw);
        self::assertStringNotContainsString('password', strtolower($raw));
        self::assertStringNotContainsString('other@test.com', $raw);
        self::assertStringNotContainsString('pi_'.$other->getId(), $raw);
    }

    public function testCustomerWithoutHistoryGetsEmptyLists(): void
    {
        $response = $this->authedRequest('GET', '/api/customers/me/export', $this->tokenFor($this->createCustomer(acceptLegalTerms: false)));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = $response->toArray();
        self::assertSame([], $data['reservations']);
        self::assertSame([], $data['lockerActions']);
        self::assertSame([], $data['legalAcceptances']);
        self::assertSame([], $data['customer']['addresses']);
        self::assertNull($data['customer']['paymentProviderCustomerId']);
    }

    public function testRequiresAnAuthenticatedCustomer(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('GET', '/api/customers/me/export')->getStatusCode());
    }

    public function testBackOfficeTokenIsRefused(): void
    {
        $this->createCustomer('same@test.com');
        $operator = $this->createBackOfficeUser('same@test.com');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me/export', $this->tokenFor($operator))->getStatusCode());
    }

    public function testThereIsNoExportByAccountId(): void
    {
        $victim = $this->createCustomer('victim@test.com');
        $token = $this->tokenFor($this->createCustomer('attacker@test.com'));

        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', '/api/customers/'.$victim->getId().'/export', $token)->getStatusCode());
    }
}
