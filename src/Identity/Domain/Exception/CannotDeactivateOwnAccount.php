<?php

namespace App\Identity\Domain\Exception;

/**
 * A back-office user may not deactivate its own account (it would lock itself out).
 * Translated to HTTP 409 by the API layer.
 */
final class CannotDeactivateOwnAccount extends \DomainException
{
    public function __construct()
    {
        parent::__construct('You cannot deactivate your own account.');
    }
}
