<?php

namespace App\Payment\Domain\Exception;

/**
 * The customer did not consent to saving their card and charging the
 * overtime on it off session (#92). Translated to HTTP 422.
 */
final class MissingPaymentConsent extends \DomainException
{
    public function __construct()
    {
        parent::__construct('offSessionConsent must be true: the card is saved to charge a possible overtime.');
    }
}
