<?php

namespace App\Payment\Domain\Exception;

/**
 * The payment provider could not be reached or rejected the request.
 * The message is technical: log it, do not show it to the customer.
 */
final class PaymentGatewayFailure extends \RuntimeException
{
    /**
     * @param bool $providerUnavailable true when the provider could not be reached, rate
     *                                  limited the request or failed on its side: the same
     *                                  request may succeed later. False when the provider
     *                                  rejected the request (invalid request, declined card…).
     */
    public function __construct(
        string $message,
        public readonly bool $providerUnavailable = false,
        ?\Throwable $previous = null,
        // Error code of the provider ("card_declined", "resource_missing"…), when known.
        public readonly ?string $providerCode = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
