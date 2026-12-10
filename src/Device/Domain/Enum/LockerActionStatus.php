<?php

namespace App\Device\Domain\Enum;

enum LockerActionStatus: string
{
    case PENDING = 'pending';
    case SENT = 'sent';
    case SUCCESS = 'success';
    case FAILED = 'failed';
    // Refused before reaching the device (access rules, #58).
    case REFUSED = 'refused';
}
