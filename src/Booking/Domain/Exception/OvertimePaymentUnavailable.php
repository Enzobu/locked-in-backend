<?php

namespace App\Booking\Domain\Exception;

/**
 * The payment provider could not create the overtime payment. Translated to
 * HTTP 503: the customer can retry.
 */
final class OvertimePaymentUnavailable extends \DomainException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The overtime payment could not be created. Please try again later.', 0, $previous);
    }
}
