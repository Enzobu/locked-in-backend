<?php

namespace App\Payment\Infrastructure\Stripe;

use App\Payment\Domain\Exception\PaymentGatewayFailure;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\ExceptionInterface;
use Stripe\Exception\PermissionException;
use Stripe\Exception\RateLimitException;

/**
 * Turns an error of the Stripe SDK into the port's PaymentGatewayFailure, as
 * StripePaymentGateway does (#98).
 */
final class StripeFailure
{
    private function __construct()
    {
    }

    /**
     * Unavailable: network error, rate limit, error on Stripe's side, or a
     * key Stripe refuses (configuration). Otherwise the request was rejected.
     */
    public static function from(ExceptionInterface $e): PaymentGatewayFailure
    {
        $unavailable = $e instanceof ApiConnectionException
            || $e instanceof RateLimitException
            || $e instanceof AuthenticationException
            || $e instanceof PermissionException
            || ($e instanceof ApiErrorException && ($e->getHttpStatus() === null || $e->getHttpStatus() >= 500));
        $code = $e instanceof ApiErrorException ? $e->getStripeCode() : null;

        return new PaymentGatewayFailure(
            $e->getMessage(),
            providerUnavailable: $unavailable,
            previous: $e,
            providerCode: is_string($code) ? $code : null,
        );
    }
}
