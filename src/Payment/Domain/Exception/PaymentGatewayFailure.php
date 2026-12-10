<?php

namespace App\Payment\Domain\Exception;

/**
 * The payment provider could not be reached or rejected the request.
 * The message is technical: log it, do not show it to the customer.
 */
final class PaymentGatewayFailure extends \RuntimeException
{
}
