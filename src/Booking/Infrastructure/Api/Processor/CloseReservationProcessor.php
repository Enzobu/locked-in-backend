<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\CloseReservation\CloseReservation;
use App\Booking\Application\CloseReservation\CloseReservationCommand;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\CloseReservationOutput;
use App\Booking\Infrastructure\Api\Dto\OvertimeChargeFailedOutput;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use App\Shared\Infrastructure\Api\ResponseStatus;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/reservations/{id}/close. The body is optional: {"actualEndsAt": "<date>"}.
 *
 * @implements ProcessorInterface<null, CloseReservationOutput|OvertimeChargeFailedOutput>
 */
final class CloseReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CloseReservation $closeReservation,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CloseReservationOutput|OvertimeChargeFailedOutput
    {
        $customer = $this->currentCustomer->get();
        $id = ReservationProvider::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        $request = $context['request'] ?? null;
        $actualEndsAt = $request instanceof Request ? $this->actualEndsAt($request) : null;

        try {
            $result = ($this->closeReservation)(new CloseReservationCommand($id, $customer, $actualEndsAt));
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        if ($result->overtimeChargeFailed) {
            if ($request instanceof Request) {
                ResponseStatus::override($request, Response::HTTP_PAYMENT_REQUIRED);
            }

            return OvertimeChargeFailedOutput::fromEntity($result->reservation);
        }

        return CloseReservationOutput::fromEntity($result->reservation);
    }

    private function actualEndsAt(Request $request): ?\DateTimeImmutable
    {
        if ($request->getContent() === '') {
            return null;
        }

        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            throw new BadRequestHttpException('Invalid JSON payload.');
        }

        $value = $payload['actualEndsAt'] ?? null;
        if (!is_string($value)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Throwable) {
            throw new BadRequestHttpException('Invalid actualEndsAt format.');
        }
    }
}
