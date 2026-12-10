<?php

namespace App\Identity\Application\DeleteCustomerAccount;

use App\Identity\Application\AnonymizeCustomer\AnonymizeCustomer;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\AccountDeletionBlocked;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Account deletion requested by the customer from the app (GDPR, App Store
 * and Google Play requirement). The current password confirms the request;
 * the personal data is then erased immediately (see AnonymizeCustomer).
 */
final class DeleteCustomerAccount
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AnonymizeCustomer $anonymizeCustomer,
    ) {
    }

    /**
     * @throws InvalidPassword        when the password does not match
     * @throws AccountDeletionBlocked when a reservation or a payment is still open
     * @throws PaymentGatewayFailure  when the payment provider cannot delete the customer
     */
    public function __invoke(Customer $customer, DeleteCustomerAccountCommand $command): void
    {
        if (!$this->passwordHasher->isPasswordValid($customer, $command->password)) {
            throw new InvalidPassword();
        }

        ($this->anonymizeCustomer)($customer, new \DateTimeImmutable());
    }
}
