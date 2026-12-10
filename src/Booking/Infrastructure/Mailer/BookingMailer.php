<?php

namespace App\Booking\Infrastructure\Mailer;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Port\BookingMailerInterface;
use App\Booking\Infrastructure\Notification\ReservationPresenter;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Symfony Mailer adapter of the Booking emails (#90, #76). Same model as the
 * Identity emails (AccountMailer):
 *
 * - Templates: templates/email/booking/<email>.{html,txt}.twig, texts in
 *   translations/emails.<locale>.yaml (fr, en, de, it).
 * - Language: the customer's preferred locale (Customer::locale).
 * - Context: scalars only (ReservationPresenter), so the queued message
 *   never carries an entity.
 * - Header X-Locked-In-Email: the email type, plus X-Locked-In-Reservation.
 * - Sending: routed to the async Messenger transport (messenger.yaml).
 */
final class BookingMailer implements BookingMailerInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly ReservationPresenter $presenter,
    ) {
    }

    public function sendReservationConfirmed(Reservation $reservation): void
    {
        $this->send($reservation, 'reservation_confirmed');
    }

    public function sendReservationEndingSoon(Reservation $reservation): void
    {
        $this->send($reservation, 'reservation_ending_soon');
    }

    public function sendOvertimeCharged(Reservation $reservation): void
    {
        $this->send($reservation, 'overtime_charged', [
            'overtimeStatus' => match (true) {
                $reservation->hasOutstandingOvertime() => 'outstanding',
                $reservation->getOvertimePaymentStatus() === PaymentStatus::SUCCEEDED => 'paid',
                default => 'processing',
            },
        ]);
    }

    public function sendReservationCancelled(Reservation $reservation): void
    {
        $this->send($reservation, 'reservation_cancelled', [
            'refund' => match ($reservation->getRefundStatus()) {
                RefundStatus::SUCCEEDED => 'refunded',
                RefundStatus::PENDING, RefundStatus::REQUIRES_ACTION => 'pending',
                RefundStatus::NOT_APPLICABLE => 'not_applicable',
                RefundStatus::FAILED, RefundStatus::CANCELED, RefundStatus::UNKNOWN => 'failed',
                RefundStatus::NONE => 'none',
            },
        ]);
    }

    public function sendLatePaymentRefunded(Reservation $reservation): void
    {
        $this->send($reservation, 'late_payment_refunded');
    }

    /**
     * @param array<string, scalar|null> $context
     */
    private function send(Reservation $reservation, string $template, array $context = []): void
    {
        $customer = $reservation->getCustomer() ?? throw new \LogicException('A reservation always has a customer.');
        $locale = $customer->getLocale();
        $details = $this->presenter->present($reservation, $locale);

        $email = (new TemplatedEmail())
            ->to(new Address((string) $customer->getEmail()))
            ->subject($this->translator->trans($template.'.subject', ['%code%' => $details['code']], 'emails', $locale))
            ->locale($locale)
            ->htmlTemplate(sprintf('email/booking/%s.html.twig', $template))
            ->textTemplate(sprintf('email/booking/%s.txt.twig', $template))
            ->context($context + [
                'reservation' => $details,
                'link' => $details['link'],
                'firstname' => $customer->getFirstname(),
                'locale' => $locale,
            ]);
        $email->getHeaders()->addTextHeader('X-Locked-In-Email', $template);
        $email->getHeaders()->addTextHeader('X-Locked-In-Reservation', (string) $details['code']);

        $this->mailer->send($email);
    }
}
