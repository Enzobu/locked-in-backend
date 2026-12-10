<?php

namespace App\Booking\Domain\Exception;

final class IncidentNotFound extends \DomainException
{
    public function __construct(public readonly int $incidentId)
    {
        parent::__construct('Not Found');
    }
}
