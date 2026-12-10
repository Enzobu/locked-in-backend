<?php

namespace App\Booking\Application\CloseReservation;

use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationAccessDenied;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentRequest;
use Psr\Log\LoggerInterface;

/**
 * Ends a reservation: computes the overtime and charges it off session on the
 * customer's saved payment method. The reservation is COMPLETED even when the
 * charge fails; the result then reports the failure.
 */
final class CloseReservation
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationPricingService $pricing,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PaymentCustomerResolver $paymentCustomers,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ReservationNotFound
     * @throws ReservationAccessDenied      when the reservation belongs to another customer
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED or ACTIVE
     */
    public function __invoke(CloseReservationCommand $command): CloseReservationResult
    {
        $reservation = $this->reservations->findById($command->reservationId)
            ?? throw new ReservationNotFound($command->reservationId);

        if (!$reservation->isOwnedBy($command->customer)) {
            throw new ReservationAccessDenied();
        }

        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        $plannedEndsAt = $reservation->getEndsAt() ?? throw new \LogicException('A reservation always has an end.');
        $actualEndsAt = $command->actualEndsAt ?? new \DateTimeImmutable();

        $overtime = $this->pricing->computeOvertime($locker, $plannedEndsAt, $actualEndsAt);
        $reservation->complete($actualEndsAt, $overtime['overtimeMinutes'], $overtime['overtimeAmountCents']);

        $chargeFailed = false;
        if ($reservation->getOvertimeAmountCents() > 0) {
            try {
                $intent = $this->paymentGateway->chargeOffSession(new PaymentRequest(
                    amountCents: $reservation->getOvertimeAmountCents(),
                    currency: $reservation->getCurrency(),
                    customerId: $this->paymentCustomers->resolve($command->customer),
                    metadata: [
                        'reservation_id' => (string) $reservation->getId(),
                        'flow' => 'overtime',
                        'customer_id' => (string) $command->customer->getId(),
                    ],
                ));
                $reservation->recordOvertimePayment($intent->id, $intent->status);
            } catch (PaymentGatewayFailure $e) {
                $this->logger->error('Overtime charge failed for reservation {id}: {error}', [
                    'id' => $reservation->getId(),
                    'error' => $e->getMessage(),
                ]);
                $reservation->recordOvertimePayment(null, PaymentStatus::FAILED);
                $chargeFailed = true;
            }
        }

        $this->reservations->save($reservation);

        return new CloseReservationResult($reservation, $chargeFailed);
    }
}
