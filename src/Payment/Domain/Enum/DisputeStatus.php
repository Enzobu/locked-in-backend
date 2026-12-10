<?php

namespace App\Payment\Domain\Enum;

/**
 * Dispute (chargeback) opened by the customer's bank on a payment of the
 * reservation (#82). Mirrors the provider's dispute statuses.
 */
enum DisputeStatus: string
{
    // Set by the application.
    case NONE = 'none';         // no dispute
    case UNKNOWN = 'unknown';   // status missing or not recognised

    // Dispute statuses reported by the provider.
    case WARNING_NEEDS_RESPONSE = 'warning_needs_response';
    case WARNING_UNDER_REVIEW = 'warning_under_review';
    case WARNING_CLOSED = 'warning_closed';
    case NEEDS_RESPONSE = 'needs_response';
    case UNDER_REVIEW = 'under_review';
    case PREVENTED = 'prevented';
    case WON = 'won';
    case LOST = 'lost';

    public static function fromProvider(?string $status): self
    {
        if ($status === null) {
            return self::UNKNOWN;
        }

        return self::tryFrom(strtolower(trim($status))) ?? self::UNKNOWN;
    }
}
