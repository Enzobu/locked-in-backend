<?php

namespace App\Payment\Domain\Enum;

/**
 * Refund state of a cancelled reservation.
 */
enum RefundStatus: string
{
    // Set by the application.
    case NONE = 'none';                     // nothing was paid, nothing to refund
    case NOT_APPLICABLE = 'not_applicable'; // paid, but the cancellation policy grants no refund
    case FAILED = 'failed';                 // the refund request failed
    case UNKNOWN = 'unknown';               // status missing or not recognised

    // Refund statuses reported by the provider.
    case PENDING = 'pending';
    case REQUIRES_ACTION = 'requires_action';
    case SUCCEEDED = 'succeeded';
    case CANCELED = 'canceled';

    public static function fromProvider(?string $status): self
    {
        if ($status === null) {
            return self::UNKNOWN;
        }

        return self::tryFrom(strtolower(trim($status))) ?? self::UNKNOWN;
    }
}
