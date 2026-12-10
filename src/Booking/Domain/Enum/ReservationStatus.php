<?php

namespace App\Booking\Domain\Enum;

enum ReservationStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case ACTIVE = 'active';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';

    /**
     * Statuses that hold a time slot and therefore conflict with new bookings.
     *
     * @return list<self>
     */
    public static function slotHolding(): array
    {
        return [self::PENDING, self::CONFIRMED, self::ACTIVE];
    }

    /**
     * Statuses of a paid reservation that has not ended (confirmed or in use).
     *
     * @return list<self>
     */
    public static function paidAndOpen(): array
    {
        return [self::CONFIRMED, self::ACTIVE];
    }
}
