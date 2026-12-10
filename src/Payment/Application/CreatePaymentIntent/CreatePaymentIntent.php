<?php

namespace App\Payment\Application\CreatePaymentIntent;

use App\Payment\Domain\Enum\PaymentFlow;
use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\CreateReservation\CreateReservationCommand;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\BookingConflict;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Identity\Application\Legal\LegalDocumentCatalog;
use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Domain\Enum\LegalDocument;
use App\Identity\Domain\Exception\LegalTermsNotAccepted;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\InvalidPaymentAmount;
use App\Payment\Domain\Exception\MissingPaymentConsent;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Exception\PaymentInitiationFailed;
use App\Payment\Domain\PaymentAmountPolicy;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentRequest;
use Psr\Log\LoggerInterface;

/**
 * Books a slot and creates the payment the customer confirms in the app.
 *
 * The slot is held (PENDING reservation) before the provider is called, so
 * two customers cannot pay for the same slot. If the provider fails, the
 * reservation is cancelled at once and the slot released (#83): a retry
 * books it again. A duplicate request for the same customer, locker and
 * window reuses the existing PENDING reservation and its payment.
 *
 * The customer must have accepted the legal documents in force and consent
 * to the off-session charge of the overtime on the saved card (#92): the
 * consent and the version of the terms of sale are stored on the reservation.
 *
 * The payment is created with the idempotency key "pi-resv-{id}": a replayed
 * request (network retry, or a reservation whose payment id was never saved)
 * gets the same payment back from the provider.
 */
final class CreatePaymentIntent
{
    public function __construct(
        private readonly LockerLookupInterface $lockers,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationPricingService $pricing,
        private readonly CreateReservation $createReservation,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PaymentCustomerResolver $paymentCustomers,
        private readonly LoggerInterface $logger,
        private readonly LegalTerms $legalTerms,
        private readonly LegalDocumentCatalog $legalDocuments,
    ) {
    }

    /**
     * @throws LegalTermsNotAccepted   when a legal document is not accepted in its current version
     * @throws MissingPaymentConsent   without consent to the off-session charge of the overtime
     * @throws LockerNotFound
     * @throws InvalidPaymentAmount
     * @throws InvalidBookingWindow
     * @throws BookingConflict         when the locker cannot be booked for the window
     * @throws PaymentInitiationFailed when the provider fails (the slot is released)
     */
    public function __invoke(CreatePaymentIntentCommand $command): CreatePaymentIntentResult
    {
        $this->legalTerms->assertAccepted($command->customer);
        if (!$command->offSessionConsent) {
            throw new MissingPaymentConsent();
        }

        $locker = $this->lockers->findLocker($command->lockerId) ?? throw new LockerNotFound();

        $existing = $this->reservations->findReusablePending($command->customer, $locker, $command->startsAt, $command->endsAt);
        if ($existing instanceof Reservation) {
            $paymentId = $existing->getPaymentIntentId();
            if ($paymentId === null || $paymentId === '') {
                // Held, but its payment id was never saved: the same key returns the same payment.
                return new CreatePaymentIntentResult($existing, $this->createPayment($existing, $command), reused: true);
            }

            return new CreatePaymentIntentResult($existing, $this->clientSecretOf($paymentId), reused: true);
        }

        $amountCents = $this->pricing->computePlannedAmountCents($locker, $command->startsAt, $command->endsAt);
        if ($amountCents <= 0) {
            throw new InvalidPaymentAmount();
        }

        $reservation = ($this->createReservation)(new CreateReservationCommand(
            customer: $command->customer,
            lockerId: $command->lockerId,
            startsAt: $command->startsAt,
            endsAt: $command->endsAt,
            plannedAmountCents: PaymentAmountPolicy::chargeableAmount($amountCents),
            paymentStatus: PaymentStatus::REQUIRES_PAYMENT_METHOD,
        ));
        $reservation->recordOffSessionConsent(new \DateTimeImmutable(), $this->legalDocuments->get(LegalDocument::TERMS_OF_SALE)->version);

        return new CreatePaymentIntentResult($reservation, $this->createPayment($reservation, $command));
    }

    /**
     * Creates the payment of a held reservation and records it.
     *
     * @return string|null the client secret
     *
     * @throws PaymentInitiationFailed
     */
    private function createPayment(Reservation $reservation, CreatePaymentIntentCommand $command): ?string
    {
        try {
            $intent = $this->paymentGateway->createPayment(new PaymentRequest(
                amountCents: $reservation->getPlannedAmountCents(),
                currency: $reservation->getCurrency(),
                customerId: $this->paymentCustomers->resolve($command->customer),
                metadata: [
                    'reservation_id' => (string) $reservation->getId(),
                    'flow' => PaymentFlow::INITIAL->value,
                    'customer_id' => (string) $command->customer->getId(),
                    'locker_id' => (string) $reservation->getLocker()?->getId(),
                ],
                idempotencyKey: 'pi-resv-'.$reservation->getId(),
                savePaymentMethod: $reservation->hasOffSessionConsent(),
            ));
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Payment intent creation failed for reservation {id}: {error}', [
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
                'provider_code' => $e->providerCode,
            ]);

            // Nothing was paid: the slot is released at once instead of waiting for the expiry.
            $reservation->failPayment(PaymentStatus::FAILED, new \DateTimeImmutable());
            $this->reservations->save($reservation);

            throw new PaymentInitiationFailed($e);
        }

        $reservation->recordPayment($intent->id, $intent->status);
        $this->reservations->save($reservation);

        return $intent->clientSecret;
    }

    private function clientSecretOf(string $paymentId): ?string
    {
        try {
            return $this->paymentGateway->retrievePayment($paymentId)->clientSecret;
        } catch (PaymentGatewayFailure $e) {
            $this->logger->warning('Payment {payment} could not be read: {error}', ['payment' => $paymentId, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
