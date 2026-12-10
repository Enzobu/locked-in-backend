<?php

namespace App\Booking\Domain\Enum;

/**
 * Who did an action recorded in a reservation's audit trail.
 */
enum AuditActorType: string
{
    case BACK_OFFICE = 'back_office';
    case CUSTOMER = 'customer';
}
