<?php

namespace App\Payment\Domain\Exception;

/**
 * The payment could not be created at the provider. The slot stays held by
 * the PENDING reservation, so a retry reuses it. Translated to HTTP 400.
 */
final class PaymentInitiationFailed extends \DomainException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Unable to create payment intent.', 0, $previous);
    }
}
