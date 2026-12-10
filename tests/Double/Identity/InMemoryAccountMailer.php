<?php

namespace App\Tests\Double\Identity;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Port\AccountMailerInterface;

/**
 * Records the emails the Identity use cases ask for (unit tests).
 */
final class InMemoryAccountMailer implements AccountMailerInterface
{
    /** @var list<array{type: string, to: string, token: ?string}> */
    public array $sent = [];

    public function sendEmailVerification(Customer $customer, string $token): void
    {
        $this->record('verify_email', (string) $customer->getEmail(), $token);
    }

    public function sendAccountAlreadyExists(Customer $customer, string $passwordResetToken): void
    {
        $this->record('account_exists', (string) $customer->getEmail(), $passwordResetToken);
    }

    public function sendPasswordReset(Customer|User $account, string $token): void
    {
        $this->record('password_reset', (string) $account->getEmail(), $token);
    }

    public function sendPasswordChanged(Customer|User $account): void
    {
        $this->record('password_changed', (string) $account->getEmail());
    }

    public function sendEmailChangeConfirmation(Customer $customer, string $token): void
    {
        $this->record('confirm_email_change', (string) $customer->getPendingEmail(), $token);
    }

    public function sendEmailChanged(Customer $customer, string $previousEmail): void
    {
        $this->record('email_changed', $previousEmail);
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_column($this->sent, 'type');
    }

    public function lastToken(): string
    {
        $last = end($this->sent);

        return $last['token'] ?? throw new \LogicException('No email with a token was sent.');
    }

    private function record(string $type, string $to, ?string $token = null): void
    {
        $this->sent[] = ['type' => $type, 'to' => $to, 'token' => $token];
    }
}
