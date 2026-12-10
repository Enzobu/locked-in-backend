<?php

namespace App\Payment\Domain;

/**
 * Amounts the payment provider accepts (#83). Stripe refuses a charge under
 * 0.50 EUR ("amount_too_small").
 *
 * - A booking priced under the minimum is charged the minimum
 *   (chargeableAmount()), the price shown in the payment sheet.
 * - An overtime under the minimum is waived (isChargeable() is false): it is
 *   not charged at all rather than overcharged.
 */
final class PaymentAmountPolicy
{
    public const MINIMUM_CENTS = 50;

    public static function isChargeable(int $amountCents): bool
    {
        return $amountCents >= self::MINIMUM_CENTS;
    }

    /**
     * The amount to charge for a booking priced $amountCents (> 0).
     */
    public static function chargeableAmount(int $amountCents): int
    {
        return max($amountCents, self::MINIMUM_CENTS);
    }
}
