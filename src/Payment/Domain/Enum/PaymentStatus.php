<?php

namespace App\Payment\Domain\Enum;

/**
 * Status of a payment (initial payment or overtime charge) as stored on the
 * reservation. Mirrors the payment intent statuses of the provider, plus the
 * values the application sets before or without a payment intent.
 */
enum PaymentStatus: string
{
    // Set by the application.
    case NONE = 'none';             // nothing to pay (no overtime)
    case UNPAID = 'unpaid';         // no payment started yet
    case PENDING = 'pending';       // charge about to be requested
    case FAILED = 'failed';         // the charge could not be requested
    case UNKNOWN = 'unknown';       // status missing or not recognised

    // Payment intent statuses reported by the provider.
    case REQUIRES_PAYMENT_METHOD = 'requires_payment_method';
    case REQUIRES_CONFIRMATION = 'requires_confirmation';
    case REQUIRES_ACTION = 'requires_action';
    case PROCESSING = 'processing';
    case REQUIRES_CAPTURE = 'requires_capture';
    case CANCELED = 'canceled';
    case SUCCEEDED = 'succeeded';

    /**
     * Maps a status reported by the payment provider. Unrecognised values
     * become UNKNOWN instead of failing.
     */
    public static function fromProvider(?string $status): self
    {
        if ($status === null) {
            return self::UNKNOWN;
        }

        return self::tryFrom(strtolower(trim($status))) ?? self::UNKNOWN;
    }
}
