<?php

namespace App\Identity\Domain\Port;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;

/**
 * Transactional emails of the Identity module (#90). Implemented with Symfony
 * Mailer; the emails are queued (Messenger) and sent by the worker, so these
 * calls never wait for the mail server.
 *
 * Tokens are passed in clear: they only exist in the email.
 */
interface AccountMailerInterface
{
    /**
     * Welcome email with the link that confirms the address of a new account.
     */
    public function sendEmailVerification(Customer $customer, string $token): void;

    /**
     * Sent instead of a second account when someone registers with an address
     * that already has one: the owner is told, with a link to choose a new
     * password. The API answers the same in both cases (#62).
     */
    public function sendAccountAlreadyExists(Customer $customer, string $passwordResetToken): void;

    public function sendPasswordReset(Customer|User $account, string $token): void;

    /**
     * Security notification once the password has changed (#64).
     */
    public function sendPasswordChanged(Customer|User $account): void;

    /**
     * Sent to the new address of an email change, with the link that confirms
     * it (#65). The email changes only once the link is used.
     */
    public function sendEmailChangeConfirmation(Customer $customer, string $token): void;

    /**
     * Security notification sent to the previous address after an email change.
     */
    public function sendEmailChanged(Customer $customer, string $previousEmail): void;
}
