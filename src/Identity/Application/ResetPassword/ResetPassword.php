<?php

namespace App\Identity\Application\ResetPassword;

use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sets the new password chosen through a reset link (#63).
 *
 * - every session of the account is revoked (JWTs issued before are refused);
 * - a customer's email address is verified by the same token: the link proves
 *   they own it;
 * - the owner is notified by email.
 */
final class ResetPassword
{
    public function __construct(
        private readonly AccountTokens $tokens,
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserRepositoryInterface $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AccountMailerInterface $mailer,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidAccountToken
     */
    public function __invoke(ResetPasswordCommand $command): Customer|User
    {
        $account = $this->tokens->redeem($command->token, AccountTokenPurpose::PASSWORD_RESET);

        $expectedType = $account instanceof Customer ? AccountType::CUSTOMER : AccountType::BACK_OFFICE;
        if ($expectedType !== $command->accountType || $account->isDeleted()) {
            throw new InvalidAccountToken();
        }

        $account->setPassword($this->passwordHasher->hashPassword($account, $command->plainPassword));
        $account->revokeSessions();

        if ($account instanceof Customer) {
            $account->markEmailVerified($this->clock->now());
            $this->customers->save($account);
        } else {
            $this->users->save($account);
        }

        $this->mailer->sendPasswordChanged($account);

        return $account;
    }
}
