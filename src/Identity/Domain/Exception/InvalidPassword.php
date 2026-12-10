<?php

namespace App\Identity\Domain\Exception;

/**
 * The password given to confirm a sensitive action does not match the account.
 * Translated to HTTP 403 by the API layer (the caller is authenticated, but
 * the confirmation failed).
 */
final class InvalidPassword extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The password is incorrect.');
    }
}
