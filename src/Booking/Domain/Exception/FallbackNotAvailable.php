<?php

namespace App\Booking\Domain\Exception;

/**
 * The self-service fallback of an incident (#99) is refused: the failure of
 * the locker is not confirmed by the platform, the reservation already
 * started, or no other locker is free.
 */
final class FallbackNotAvailable extends BookingConflict
{
    public static function failureNotConfirmed(): self
    {
        return new self('The failure of the locker is not confirmed: try to open it again, or wait for the support to handle the incident.');
    }

    public static function notApplicable(): self
    {
        return new self('This fallback only applies to a locker that does not open, on a paid reservation never opened, during its opening window.');
    }

    public static function noLockerAvailable(): self
    {
        return new self('No other locker of this bay is free for the rest of the reservation: ask for a refund instead.');
    }
}
