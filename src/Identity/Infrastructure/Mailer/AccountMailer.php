<?php

namespace App\Identity\Infrastructure\Mailer;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Port\AccountMailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Symfony Mailer adapter of the Identity emails (#90).
 *
 * - Templates: templates/email/identity/<email>.{html,txt}.twig, texts in
 *   translations/emails.<locale>.yaml (fr, en, de, it).
 * - Language: the customer's preferred locale; back-office emails are in
 *   French (User has no language yet).
 * - Links: the customer links open the mobile app (CUSTOMER_APP_URL, deep
 *   link), the back-office links the back-office front (BACKOFFICE_APP_URL).
 * - Sender: MAILER_FROM, set on every email by config/packages/mailer.yaml.
 * - Sending: routed to the async Messenger transport (messenger.yaml).
 */
final class AccountMailer implements AccountMailerInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        #[Autowire(env: 'CUSTOMER_APP_URL')]
        private readonly string $customerAppUrl,
        #[Autowire(env: 'BACKOFFICE_APP_URL')]
        private readonly string $backOfficeAppUrl,
    ) {
    }

    public function sendEmailVerification(Customer $customer, string $token): void
    {
        $this->send($customer, 'verify_email', [
            'link' => $this->link($customer, 'verify-email', $token),
        ]);
    }

    public function sendAccountAlreadyExists(Customer $customer, string $passwordResetToken): void
    {
        $this->send($customer, 'account_exists', [
            'link' => $this->link($customer, 'reset-password', $passwordResetToken),
        ]);
    }

    public function sendPasswordReset(Customer|User $account, string $token): void
    {
        $this->send($account, 'password_reset', [
            'link' => $this->link($account, 'reset-password', $token),
        ]);
    }

    public function sendPasswordChanged(Customer|User $account): void
    {
        $this->send($account, 'password_changed');
    }

    public function sendEmailChangeConfirmation(Customer $customer, string $token): void
    {
        $this->send($customer, 'confirm_email_change', [
            'newEmail' => $customer->getPendingEmail(),
            'link' => $this->link($customer, 'confirm-email-change', $token),
        ], to: $customer->getPendingEmail() ?? throw new \LogicException('No pending email to confirm.'));
    }

    public function sendEmailChanged(Customer $customer, string $previousEmail): void
    {
        $this->send($customer, 'email_changed', ['newEmail' => $customer->getEmail()], to: $previousEmail);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(Customer|User $account, string $template, array $context = [], ?string $to = null): void
    {
        $locale = $account instanceof Customer ? $account->getLocale() : Customer::DEFAULT_LOCALE;

        $email = (new TemplatedEmail())
            ->to(new Address($to ?? (string) $account->getEmail()))
            ->subject($this->translator->trans($template.'.subject', [], 'emails', $locale))
            ->locale($locale)
            ->htmlTemplate(sprintf('email/identity/%s.html.twig', $template))
            ->textTemplate(sprintf('email/identity/%s.txt.twig', $template))
            ->context($context + ['firstname' => $account->getFirstname(), 'locale' => $locale]);
        $email->getHeaders()->addTextHeader('X-Locked-In-Email', $template);

        $this->mailer->send($email);
    }

    private function link(Customer|User $account, string $path, string $token): string
    {
        $base = $account instanceof Customer ? $this->customerAppUrl : $this->backOfficeAppUrl;

        return sprintf('%s/%s?token=%s', rtrim($base, '/'), $path, rawurlencode($token));
    }
}
