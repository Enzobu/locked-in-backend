<?php

namespace App\Identity\Domain\Exception;

/**
 * Unknown, expired, already used or revoked refresh token: log in again.
 */
final class InvalidRefreshToken extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Invalid refresh token. Please log in again.');
    }
}
