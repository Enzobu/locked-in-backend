<?php

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Device\Domain\Entity\LockerAction;

/**
 * Account that asked for a locker action: a back-office user or a customer.
 * Never the account entity itself (password hash).
 */
final class ActionRequester
{
    public const BACK_OFFICE = 'back_office';
    public const CUSTOMER = 'customer';

    public function __construct(
        public readonly string $type,
        public readonly ?int $id,
        public readonly ?string $email,
        public readonly ?string $firstname,
        public readonly ?string $lastname,
    ) {
    }

    public static function fromAction(LockerAction $action): ?self
    {
        if (($user = $action->getRequestedByUser()) !== null) {
            return new self(self::BACK_OFFICE, $user->getId(), $user->getEmail(), $user->getFirstname(), $user->getLastname());
        }
        if (($customer = $action->getRequestedByCustomer()) !== null) {
            return new self(self::CUSTOMER, $customer->getId(), $customer->getEmail(), $customer->getFirstname(), $customer->getLastname());
        }

        return null;
    }
}
