<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\SettleOvertime\SettleOvertime;
use App\Booking\Application\SettleOvertime\SettleOvertimeCommand;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\OvertimePaymentOutput;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/reservations/{id}/overtime-payment (#75). No body.
 *
 * @implements ProcessorInterface<null, OvertimePaymentOutput>
 */
final class SettleOvertimeProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SettleOvertime $settleOvertime,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): OvertimePaymentOutput
    {
        $customer = $this->currentCustomer->get();
        $id = ReservationProvider::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        try {
            $result = ($this->settleOvertime)(new SettleOvertimeCommand($id, $customer));
        } catch (\DomainException $e) {
            throw BookingHttpErrors::translate($e) ?? $e;
        }

        return OvertimePaymentOutput::fromResult($result);
    }
}
