<?php

namespace App\Catalog\Domain\Exception;

/**
 * Raised when a locker bay's maximum duration is below its minimum duration.
 * Translated to HTTP 422 by the API layer.
 */
final class InvalidDurationRange extends \DomainException
{
    public function __construct()
    {
        parent::__construct('maxDuration must be greater than or equal to minDuration.');
    }
}
