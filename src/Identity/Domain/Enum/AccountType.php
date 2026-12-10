<?php

namespace App\Identity\Domain\Enum;

/**
 * The two populations of accounts, each with its own API and login (#107).
 */
enum AccountType: string
{
    case CUSTOMER = 'customer';
    case BACK_OFFICE = 'back_office';
}
