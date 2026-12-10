<?php

namespace App\Payment\Domain\Exception;

/**
 * The computed amount cannot be charged (zero or negative). Translated to HTTP 400.
 */
final class InvalidPaymentAmount extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Invalid computed payment amount.');
    }
}
