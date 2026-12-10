<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\CreateReservationInput;
use App\Booking\Infrastructure\Api\Resource\ReservationResource;

/**
 * POST /api/reservations.
 *
 * @implements ProcessorInterface<CreateReservationInput, ReservationResource>
 */
final class CreateReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CreateReservation $createReservation,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param CreateReservationInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReservationResource
    {
        $command = $data->toCommand($this->currentCustomer->get());

        try {
            $reservation = ($this->createReservation)($command ?? throw new LockerNotFound());
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        return ReservationResource::fromEntity($reservation);
    }
}
