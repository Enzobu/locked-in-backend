<?php

namespace App\Identity\Domain\Exception;

/**
 * The link is unknown, expired or already used.
 */
final class InvalidAccountToken extends \DomainException
{
    public function __construct()
    {
        parent::__construct('This link is invalid or has expired. Please request a new one.');
    }
}
