<?php

namespace App\Payment\Domain\Enum;

/**
 * State of the monthly payout of a company (#98).
 */
enum PayoutStatus: string
{
    // To transfer: the company's account is not active yet, or the transfer is being retried.
    case PENDING = 'pending';
    // Transferred to the company's account.
    case PAID = 'paid';
    // The provider refused the transfer (balance, account…): retried at the next run.
    case FAILED = 'failed';
    // Below the minimum, or negative (refunds): added to the next payout.
    case CARRIED_OVER = 'carried_over';

    /**
     * @return list<self>
     */
    public static function toTransfer(): array
    {
        return [self::PENDING, self::FAILED];
    }
}
