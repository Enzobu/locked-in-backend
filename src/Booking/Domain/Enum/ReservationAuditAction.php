<?php

namespace App\Booking\Domain\Enum;

/**
 * What was done on a reservation, as recorded in its audit trail (#88, #99).
 */
enum ReservationAuditAction: string
{
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';
    case CLOSED = 'closed';
    case OVERTIME_CHARGE_RETRIED = 'overtime_charge_retried';
    case OVERTIME_REMINDER_SENT = 'overtime_reminder_sent';
    case LOCKER_REASSIGNED = 'locker_reassigned';
    case EXTENDED = 'extended';
    case INCIDENT_REPORTED = 'incident_reported';
    case INCIDENT_ACKNOWLEDGED = 'incident_acknowledged';
    case INCIDENT_RESOLVED = 'incident_resolved';
}
