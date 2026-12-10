<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use App\Identity\Domain\Enum\AccountType;

/**
 * The customer and back-office password operations share their processors;
 * the back-office ones declare `extraProperties: ['account_type' => 'back_office']`.
 */
final class AccountTypeOfOperation
{
    public const EXTRA_PROPERTY = 'account_type';

    public static function get(Operation $operation): AccountType
    {
        return AccountType::from($operation->getExtraProperties()[self::EXTRA_PROPERTY] ?? AccountType::CUSTOMER->value);
    }
}
