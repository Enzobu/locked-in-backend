<?php

namespace App\Payment\Domain\Enum;

/**
 * What a document bills (#91): the booked slot (initial payment) or the
 * overtime charged at the closing.
 */
enum InvoicePurpose: string
{
    case BOOKING = 'booking';
    case OVERTIME = 'overtime';
}
