<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\CancelReservation\CancelReservation;
use App\Booking\Application\CancelReservation\CancelReservationCommand;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\UpdateReservationInput;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use App\Booking\Infrastructure\Api\Resource\ReservationResource;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * PATCH /api/reservations/{id}.
 *
 * Customers may only drive a reservation to CANCELLED (the mobile app sends
 * {"status":"cancelled"}). Every other status transition is rejected so a
 * customer cannot, for instance, self-confirm a reservation without paying.
 *
 * @implements ProcessorInterface<UpdateReservationInput, ReservationResource>
 */
final class UpdateReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly CurrentCustomer $currentCustomer,
        private readonly CancelReservation $cancelReservation,
    ) {
    }

    /**
     * @param UpdateReservationInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReservationResource
    {
        $customer = $this->currentCustomer->get();
        $id = ReservationProvider::id($uriVariables);
        $reservation = $id !== null ? $this->reservations->findOneOwnedBy($id, $customer) : null;
        if ($reservation === null) {
            throw new NotFoundHttpException('Not Found');
        }

        $current = $reservation->getStatus();
        $requested = $data->status;

        if ($requested === null || $requested === $current) {
            return ReservationResource::fromEntity($reservation);
        }

        if ($requested !== ReservationStatus::CANCELLED) {
            throw new UnprocessableEntityHttpException(sprintf(
                'Status transition "%s" -> "%s" is not allowed.',
                $current->value,
                $requested->value,
            ));
        }

        try {
            $reservation = ($this->cancelReservation)(new CancelReservationCommand((int) $reservation->getId(), $customer));
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        return ReservationResource::fromEntity($reservation);
    }
}
