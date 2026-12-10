<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use Symfony\Component\HttpFoundation\Response;

final class StripePaymentControllerCoverageTest extends AbstractApiTestCase
{
    public function testCreateIntentRejectsInvalidInputs(): void
    {
        $token = $this->tokenFor($this->createCustomer('payment-errors@test.com', 'password'));

        // No body nor Content-Type: refused by API Platform (400 before #105).
        self::assertSame(
            Response::HTTP_UNSUPPORTED_MEDIA_TYPE,
            $this->authedRequest('POST', '/api/payments/intents', $token, [])->getStatusCode()
        );

        // Missing fields: 422 with one violation per field (400 before #105).
        $missing = $this->client->request('POST', '/api/payments/intents', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Content-Type' => 'application/json'],
            'body' => '{}',
        ]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $missing->getStatusCode());
        self::assertEqualsCanonicalizing(
            ['locker', 'startsAt', 'endsAt', 'offSessionConsent'],
            array_column($missing->toArray(false)['violations'], 'propertyPath'),
        );

        self::assertSame(
            Response::HTTP_BAD_REQUEST,
            $this->authedRequest('POST', '/api/payments/intents', $token, [
                'locker' => '/api/lockers/999999',
                'startsAt' => $this->future(1)->format(\DateTimeInterface::ATOM),
                'endsAt' => $this->future(1, 11)->format(\DateTimeInterface::ATOM),
                'offSessionConsent' => true,
            ])->getStatusCode()
        );

        $locker = $this->createLocker();
        self::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $this->authedRequest('POST', '/api/payments/intents', $token, [
                'locker' => '/api/lockers/'.$locker->getId(),
                'startsAt' => 'bad-date',
                'endsAt' => $this->future(1, 11)->format(\DateTimeInterface::ATOM),
                'offSessionConsent' => true,
            ])->getStatusCode()
        );
    }

    /**
     * #92: no booking without the consent to the off-session charge of the overtime.
     */
    public function testCreateIntentRequiresTheOffSessionConsent(): void
    {
        $this->useInMemoryPaymentGateway();
        $token = $this->tokenFor($this->createCustomer('payment-consent@test.com', 'password'));
        $locker = $this->createLocker();

        $response = $this->authedRequest('POST', '/api/payments/intents', $token, [
            'locker' => (string) $locker->getId(),
            'startsAt' => $this->future(1, 10)->format(\DateTimeInterface::ATOM),
            'endsAt' => $this->future(1, 12)->format(\DateTimeInterface::ATOM),
            'offSessionConsent' => false,
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame(['offSessionConsent'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    /**
     * #92: a customer who has not accepted the legal documents in force cannot book.
     */
    public function testCreateIntentRequiresTheCurrentLegalTerms(): void
    {
        $this->useInMemoryPaymentGateway();
        $token = $this->tokenFor($this->createCustomer('payment-terms@test.com', 'password', acceptLegalTerms: false));
        $locker = $this->createLocker();

        $response = $this->authedRequest('POST', '/api/payments/intents', $token, [
            'locker' => (string) $locker->getId(),
            'startsAt' => $this->future(1, 10)->format(\DateTimeInterface::ATOM),
            'endsAt' => $this->future(1, 12)->format(\DateTimeInterface::ATOM),
            'offSessionConsent' => true,
        ]);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('terms_of_service', $response->toArray(false)['detail']);
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(Reservation::class)->findAll());
    }

    public function testCreateIntentReusesExistingPendingReservation(): void
    {
        $customer = $this->createCustomer('payment-reuse@test.com', 'password');
        $locker = $this->createLocker(LockerStatus::AVAILABLE);
        $startsAt = $this->future(2, 10);
        $endsAt = $this->future(2, 12);
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt($startsAt)
            ->setEndsAt($endsAt)
            ->setCurrency('eur')
            ->setPlannedAmountCents(2400);
        $reservation->recordPayment('pi_existing', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $this->em->persist($reservation);
        $this->em->flush();

        $response = $this->authedRequest('POST', '/api/payments/intents', $this->tokenFor($customer), [
            'locker' => '/api/lockers/'.$locker->getId(),
            'startsAt' => $startsAt->format(\DateTimeInterface::ATOM),
            'endsAt' => $endsAt->format(\DateTimeInterface::ATOM),
            'offSessionConsent' => true,
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertTrue($response->toArray()['idempotentReuse']);
    }

    /**
     * #83: the real Stripe adapter without a secret key: Stripe is unavailable,
     * the slot is released and the client gets a generic 503.
     */
    public function testCreateIntentReleasesTheSlotWhenStripeIsUnavailable(): void
    {
        $customer = $this->createCustomer('payment-create@test.com', 'password');
        $locker = $this->createLocker(LockerStatus::AVAILABLE);
        $startsAt = $this->future(4, 10);
        $endsAt = $this->future(4, 12);

        $response = $this->authedRequest('POST', '/api/payments/intents', $this->tokenFor($customer), [
            'locker' => (string) $locker->getId(),
            'startsAt' => $startsAt->format(\DateTimeInterface::ATOM),
            'endsAt' => $endsAt->format(\DateTimeInterface::ATOM),
            'offSessionConsent' => true,
        ]);

        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
        self::assertSame('30', $response->getHeaders(false)['retry-after'][0] ?? null);
        self::assertSame('The payment service is temporarily unavailable. Please retry.', $response->toArray(false)['detail']);
        $this->em->clear();
        $reservations = $this->em->getRepository(Reservation::class)->findAll();
        self::assertCount(1, $reservations);
        self::assertSame(ReservationStatus::CANCELLED, $reservations[0]->getStatus());
    }

    public function testARejectedPaymentAnswers502WithoutTheProviderMessage(): void
    {
        $gateway = $this->useInMemoryPaymentGateway();
        $gateway->failing = true;
        $customer = $this->createCustomer('payment-rejected@test.com', 'password');
        $locker = $this->createLocker(LockerStatus::AVAILABLE);

        $response = $this->authedRequest('POST', '/api/payments/intents', $this->tokenFor($customer), [
            'locker' => (string) $locker->getId(),
            'startsAt' => $this->future(4, 10)->format(\DateTimeInterface::ATOM),
            'endsAt' => $this->future(4, 12)->format(\DateTimeInterface::ATOM),
            'offSessionConsent' => true,
        ]);

        self::assertSame(Response::HTTP_BAD_GATEWAY, $response->getStatusCode());
        self::assertSame('The payment could not be created.', $response->toArray(false)['detail']);
        self::assertStringNotContainsString('Card declined', $response->getContent(false));
    }

    public function testCloseReservationSuccessAndValidationBranches(): void
    {
        $customer = $this->createCustomer('close@test.com', 'password');
        $other = $this->createCustomer('close-other@test.com', 'password');
        $locker = $this->createLocker(LockerStatus::OCCUPIED);
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt(new \DateTimeImmutable('-2 hours'))
            ->setEndsAt(new \DateTimeImmutable('+1 hour'))
            ->setCurrency('eur')
            ->setPlannedAmountCents(1200);
        $reservation->confirmPayment();
        $reservation->start();
        $this->em->persist($reservation);
        $this->em->flush();

        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->authedRequest('POST', '/api/reservations/'.$reservation->getId().'/close', $this->tokenFor($other), [])->getStatusCode()
        );

        // A body is ignored: the reservation ends at the server time (#75).
        $before = new \DateTimeImmutable('-1 second');
        $response = $this->authedRequest('POST', '/api/reservations/'.$reservation->getId().'/close', $this->tokenFor($customer), [
            'actualEndsAt' => (new \DateTimeImmutable('+30 minutes'))->format(\DateTimeInterface::ATOM),
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(ReservationStatus::COMPLETED->value, $response->toArray()['status']);
        $actualEndsAt = new \DateTimeImmutable($response->toArray()['actualEndsAt']);
        self::assertGreaterThanOrEqual($before, $actualEndsAt);
        self::assertLessThanOrEqual(new \DateTimeImmutable('+1 second'), $actualEndsAt);
    }

    public function testCloseReservationReportsOvertimePaymentFailure(): void
    {
        $customer = $this->createCustomer('close-overtime@test.com', 'password');
        $locker = $this->createLocker(LockerStatus::OCCUPIED);
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt(new \DateTimeImmutable('-3 hours'))
            ->setEndsAt(new \DateTimeImmutable('-1 hour'))
            ->setCurrency('eur')
            ->setPlannedAmountCents(1200);
        $reservation->recordOffSessionConsent(new \DateTimeImmutable('-1 day'), 'test');
        $reservation->confirmPayment();
        $reservation->start();
        $this->em->persist($reservation);
        $this->em->flush();

        $response = $this->authedRequest('POST', '/api/reservations/'.$reservation->getId().'/close', $this->tokenFor($customer));

        // The reservation is completed: 200, with the unpaid overtime reported (#75).
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('completed', $body['status']);
        self::assertSame('failed', $body['overtimePaymentStatus']);
        self::assertTrue($body['overtimeOutstanding']);
        self::assertStringNotContainsString('Stripe', $response->getContent());
    }
}
