<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\CancelReservation\CancelReservation;
use App\Booking\Application\CancelReservation\CancelReservationCommand;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use App\Booking\Infrastructure\Api\Resource\ReservationResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/reservations/{id}/cancel (#76). No body.
 *
 * @implements ProcessorInterface<null, ReservationResource>
 */
final class CancelReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CancelReservation $cancelReservation,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReservationResource
    {
        $customer = $this->currentCustomer->get();
        $id = ReservationProvider::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        try {
            $reservation = ($this->cancelReservation)(new CancelReservationCommand($id, $customer));
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        return ReservationResource::fromEntity($reservation);
    }
}
