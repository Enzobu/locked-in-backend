<?php

namespace App\Identity\Domain\Enum;

/**
 * What a one-time account token sent by email allows.
 */
enum AccountTokenPurpose: string
{
    /** Proves the customer owns the email address given at registration (#62). */
    case EMAIL_VERIFICATION = 'email_verification';

    /** Lets the owner of the email address choose a new password (#63). */
    case PASSWORD_RESET = 'password_reset';

    /**
     * Proves the customer owns the new address of an email change (#65, #78).
     */
    case EMAIL_CHANGE = 'email_change';

    /**
     * How long a token stays valid.
     */
    public function lifetime(): \DateInterval
    {
        return match ($this) {
            self::EMAIL_VERIFICATION => new \DateInterval('P2D'),
            self::PASSWORD_RESET => new \DateInterval('PT1H'),
            self::EMAIL_CHANGE => new \DateInterval('P1D'),
        };
    }
}
