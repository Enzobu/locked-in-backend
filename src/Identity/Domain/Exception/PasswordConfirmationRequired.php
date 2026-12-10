<?php

namespace App\Identity\Domain\Exception;

/**
 * A sensitive change (new email address) was asked for without the current
 * password that confirms it. Translated to HTTP 422 by the API layer.
 */
final class PasswordConfirmationRequired extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The current password is required to change the email address.');
    }
}
