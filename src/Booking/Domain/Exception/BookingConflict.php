<?php

namespace App\Booking\Domain\Exception;

/**
 * The request is valid but conflicts with the current state (slot taken,
 * locker unavailable, forbidden transition). Translated to HTTP 409.
 */
abstract class BookingConflict extends \DomainException
{
}
