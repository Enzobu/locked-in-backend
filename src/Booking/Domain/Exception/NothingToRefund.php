<?php

namespace App\Booking\Domain\Exception;

final class NothingToRefund extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('Nothing left to refund on this reservation: it is not paid or already fully refunded.');
    }
}
