<?php

namespace App\Identity\Domain\Exception;

/**
 * Raised when an email address is already attached to another customer account.
 * Translated to HTTP 409 by the API layer.
 */
final class EmailAlreadyInUse extends \DomainException
{
    public function __construct(public readonly string $email, ?\Throwable $previous = null)
    {
        parent::__construct('An account already exists with this email.', 0, $previous);
    }
}
