<?php

namespace App\Booking\Application\CancelReservation;

/**
 * Refund that goes with a cancellation: the cancellation policy (customer
 * cancellation, default of the back office), or a choice of the back
 * office (#88): full, none, or a given amount.
 */
final readonly class CancellationRefund
{
    public const POLICY = 'policy';
    public const FULL = 'full';
    public const NONE = 'none';
    public const PARTIAL = 'partial';

    public const MODES = [self::POLICY, self::FULL, self::NONE, self::PARTIAL];

    private function __construct(
        public string $mode,
        public ?int $amountCents = null,
    ) {
    }

    public static function policy(): self
    {
        return new self(self::POLICY);
    }

    public static function full(): self
    {
        return new self(self::FULL);
    }

    public static function none(): self
    {
        return new self(self::NONE);
    }

    public static function partial(int $amountCents): self
    {
        return new self(self::PARTIAL, $amountCents);
    }
}
