<?php

namespace App\Payment\Application\CreatePaymentIntent;

use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\CreateReservation\CreateReservationCommand;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\BookingConflict;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\InvalidPaymentAmount;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Exception\PaymentInitiationFailed;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentRequest;
use Psr\Log\LoggerInterface;

/**
 * Books a slot and creates the payment the customer confirms in the app.
 *
 * The slot is held (PENDING reservation) before the provider is called, so
 * two customers cannot pay for the same slot. A duplicate request for the
 * same customer, locker and window reuses the existing PENDING reservation.
 */
final class CreatePaymentIntent
{
    private const CURRENCY = 'eur';

    public function __construct(
        private readonly LockerLookupInterface $lockers,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationPricingService $pricing,
        private readonly CreateReservation $createReservation,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PaymentCustomerResolver $paymentCustomers,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws LockerNotFound
     * @throws InvalidPaymentAmount
     * @throws InvalidBookingWindow
     * @throws BookingConflict         when the locker cannot be booked for the window
     * @throws PaymentInitiationFailed when the provider rejects the payment (the slot stays held)
     */
    public function __invoke(CreatePaymentIntentCommand $command): CreatePaymentIntentResult
    {
        $locker = $this->lockers->findLocker($command->lockerId) ?? throw new LockerNotFound();

        $existing = $this->reservations->findReusablePending($command->customer, $locker, $command->startsAt, $command->endsAt);
        if ($existing instanceof Reservation) {
            return new CreatePaymentIntentResult($existing, $this->clientSecretOf($existing), reused: true);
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
            plannedAmountCents: $amountCents,
            paymentStatus: PaymentStatus::REQUIRES_PAYMENT_METHOD,
        ));

        try {
            $intent = $this->paymentGateway->createPayment(new PaymentRequest(
                amountCents: $amountCents,
                currency: self::CURRENCY,
                customerId: $this->paymentCustomers->resolve($command->customer),
                metadata: [
                    'reservation_id' => (string) $reservation->getId(),
                    'flow' => 'initial',
                    'customer_id' => (string) $command->customer->getId(),
                    'locker_id' => (string) $locker->getId(),
                ],
                idempotencyKey: 'pi-resv-'.$reservation->getId(),
            ));
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Payment intent creation failed for reservation {id}: {error}', [
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
            ]);

            throw new PaymentInitiationFailed($e);
        }

        $reservation->recordPayment($intent->id, $intent->status);
        $this->reservations->save($reservation);

        return new CreatePaymentIntentResult($reservation, $intent->clientSecret);
    }

    private function clientSecretOf(Reservation $reservation): ?string
    {
        $paymentId = $reservation->getPaymentIntentId();
        if ($paymentId === null || $paymentId === '') {
            return null;
        }

        try {
            return $this->paymentGateway->retrievePayment($paymentId)->clientSecret;
        } catch (PaymentGatewayFailure) {
            return null;
        }
    }
}
