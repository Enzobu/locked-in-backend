<?php

namespace App\Identity\Domain\Exception;

/**
 * The customer account was anonymized (#66): it can no longer be edited nor
 * reactivated, otherwise personal data would be attached to it again.
 * Translated to HTTP 409.
 */
final class CustomerAnonymized extends \DomainException
{
    public function __construct()
    {
        parent::__construct('This customer account was anonymized: it can no longer be edited or reactivated.');
    }
}
