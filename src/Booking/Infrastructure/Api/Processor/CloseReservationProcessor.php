<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\CloseReservation\CloseReservation;
use App\Booking\Application\CloseReservation\CloseReservationCommand;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\CloseReservationOutput;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/reservations/{id}/close. No body: the reservation ends at the
 * server time (#75).
 *
 * @implements ProcessorInterface<null, CloseReservationOutput>
 */
final class CloseReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CloseReservation $closeReservation,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CloseReservationOutput
    {
        $customer = $this->currentCustomer->get();
        $id = ReservationProvider::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        try {
            $result = ($this->closeReservation)(new CloseReservationCommand($id, $customer));
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        return CloseReservationOutput::fromEntity($result->reservation);
    }
}
