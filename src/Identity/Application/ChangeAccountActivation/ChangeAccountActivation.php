<?php

namespace App\Identity\Application\ChangeAccountActivation;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Exception\CannotDeactivateOwnAccount;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;

/**
 * Deactivates (soft delete) or reactivates a customer or back-office account.
 * A deactivated account can no longer log in, and its tokens are refused on
 * the next request (ActiveUserChecker).
 */
final class ChangeAccountActivation
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserRepositoryInterface $users,
    ) {
    }

    public function deactivateCustomer(Customer $customer): Customer
    {
        if (!$customer->isDeleted()) {
            $customer->softDelete();
            $this->customers->save($customer);
        }

        return $customer;
    }

    /**
     * @throws CustomerAnonymized
     */
    public function reactivateCustomer(Customer $customer): Customer
    {
        if ($customer->isAnonymized()) {
            throw new CustomerAnonymized();
        }

        if ($customer->isDeleted()) {
            $customer->restore();
            $this->customers->save($customer);
        }

        return $customer;
    }

    /**
     * @throws CannotDeactivateOwnAccount
     */
    public function deactivateUser(User $user, User $actor): User
    {
        if ($user->getId() !== null && $user->getId() === $actor->getId()) {
            throw new CannotDeactivateOwnAccount();
        }

        if (!$user->isDeleted()) {
            $user->softDelete();
            $this->users->save($user);
        }

        return $user;
    }

    public function reactivateUser(User $user): User
    {
        if ($user->isDeleted()) {
            $user->restore();
            $this->users->save($user);
        }

        return $user;
    }
}
