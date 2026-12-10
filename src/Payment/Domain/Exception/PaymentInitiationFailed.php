<?php

namespace App\Payment\Domain\Exception;

/**
 * The payment could not be created at the provider. The reservation was
 * cancelled and the slot released, so the customer can simply retry.
 * Translated to HTTP 503 when the provider is unavailable, 502 otherwise;
 * the provider's message is logged, never returned.
 */
final class PaymentInitiationFailed extends \DomainException
{
    public function __construct(?PaymentGatewayFailure $previous = null)
    {
        parent::__construct('Unable to create payment intent.', 0, $previous);
    }

    public function isProviderUnavailable(): bool
    {
        $previous = $this->getPrevious();

        return $previous instanceof PaymentGatewayFailure && $previous->providerUnavailable;
    }
}
