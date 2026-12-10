<?php

namespace App\Payment\Domain\Enum;

/**
 * State of the payout account of a company at the payment provider (#98,
 * Stripe Connect Express account).
 */
enum PayoutAccountStatus: string
{
    // No account created yet: the company never started the onboarding.
    case NOT_CREATED = 'not_created';
    // Account created, onboarding not finished (identity, bank account…).
    case ONBOARDING = 'onboarding';
    // Transfers and payouts enabled: the company can be paid.
    case ACTIVE = 'active';
    // The provider suspended transfers or payouts (missing or rejected information).
    case RESTRICTED = 'restricted';
}
