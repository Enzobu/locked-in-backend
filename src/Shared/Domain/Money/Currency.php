<?php

namespace App\Shared\Domain\Money;

/**
 * Currencies of the platform (#97). Every amount is in cents of the currency
 * stored next to it (Reservation, Invoice, Payout), in the lowercase ISO 4217
 * code Stripe uses.
 *
 * The platform only sells in euros: a reservation is created in DEFAULT, and
 * every later amount (payment, overtime, refund, invoice, payout) uses the
 * currency of its reservation, never a currency of its own.
 */
enum Currency: string
{
    case EUR = 'eur';

    public const DEFAULT = self::EUR;
}
