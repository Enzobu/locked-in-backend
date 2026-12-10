<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\OpenReservationLocker\OpenReservationLocker;
use App\Booking\Application\OpenReservationLocker\OpenReservationLockerCommand;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\LockerOpeningOutput;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/reservations/{id}/open (#58). No body.
 *
 * @implements ProcessorInterface<null, LockerOpeningOutput>
 */
final class OpenReservationLockerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly OpenReservationLocker $openReservationLocker,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): LockerOpeningOutput
    {
        $customer = $this->currentCustomer->get();
        $id = ReservationProvider::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        try {
            $result = ($this->openReservationLocker)(new OpenReservationLockerCommand($id, $customer));
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        if (($error = BookingHttpErrors::lockerCommand($result->command->outcome)) !== null) {
            throw $error;
        }

        return LockerOpeningOutput::fromResult($result);
    }
}
