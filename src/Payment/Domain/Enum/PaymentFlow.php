<?php

namespace App\Payment\Domain\Enum;

/**
 * Which payment of a reservation a provider payment is, sent in its metadata
 * ("flow") and read back by the webhook.
 */
enum PaymentFlow: string
{
    // The booking, paid in the app.
    case INITIAL = 'initial';
    // The overtime, charged off session or paid in the app.
    case OVERTIME = 'overtime';
}
