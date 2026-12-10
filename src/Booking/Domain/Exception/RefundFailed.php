<?php

namespace App\Booking\Domain\Exception;

/**
 * The payment provider did not accept the refund (unavailable or refused).
 * The failure is recorded on the reservation (refundStatus "failed").
 */
final class RefundFailed extends \DomainException
{
    public function __construct(public readonly bool $providerUnavailable)
    {
        parent::__construct('The refund could not be made by the payment provider.');
    }
}
