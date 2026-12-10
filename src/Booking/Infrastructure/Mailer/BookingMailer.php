<?php

namespace App\Booking\Infrastructure\Mailer;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentResolution;
use App\Booking\Domain\Port\BookingMailerInterface;
use App\Booking\Infrastructure\Notification\ReservationPresenter;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Identity\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
    // Language of the alerts to the back office (back-office accounts have no locale).
    private const BACK_OFFICE_LOCALE = 'fr';

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly ReservationPresenter $presenter,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(env: 'SUPPORT_EMAIL')]
        private readonly string $supportEmail,
        #[Autowire(env: 'BACKOFFICE_APP_URL')]
        private readonly string $backOfficeUrl,
    ) {
    }

    public function sendReservationRefunded(Reservation $reservation, int $amountCents): void
    {
        $customer = $reservation->getCustomer() ?? throw new \LogicException('A reservation always has a customer.');
        $this->send($reservation, 'reservation_refunded', [
            'refundAmount' => $this->presenter->money($amountCents, $reservation->getCurrency(), $customer->getLocale()),
        ]);
    }

    public function sendIncidentResolved(Incident $incident): void
    {
        $this->send($incident->getReservation(), 'incident_resolved', [
            'resolution' => ($incident->getResolution() ?? IncidentResolution::NO_ACTION)->value,
            'note' => $incident->getResolutionNote(),
        ]);
    }

    public function sendIncidentReported(Incident $incident): void
    {
        $recipients = $this->backOfficeRecipients($incident);
        if ($recipients === []) {
            return;
        }

        $reservation = $incident->getReservation();
        $customer = $reservation->getCustomer();
        $locale = self::BACK_OFFICE_LOCALE;
        $details = $this->presenter->present($reservation, $locale);
        $diagnostics = $incident->getDiagnostics();

        $email = (new TemplatedEmail())
            ->to(...$recipients)
            ->subject($this->translator->trans('incident_reported.subject', ['%code%' => $details['code']], 'emails', $locale))
            ->locale($locale)
            ->htmlTemplate('email/booking/incident_reported.html.twig')
            ->textTemplate('email/booking/incident_reported.txt.twig')
            ->context([
                'reservation' => $details,
                'incident' => [
                    'id' => $incident->getId(),
                    'type' => $incident->getType()->value,
                    'description' => $incident->getDescription(),
                    'customer' => $customer !== null ? trim(sprintf('%s %s <%s>', $customer->getFirstname(), $customer->getLastname(), $customer->getEmail())) : null,
                    'lockerStatus' => is_string($diagnostics['lockerStatus'] ?? null) ? $diagnostics['lockerStatus'] : null,
                    'failureConfirmed' => ($diagnostics['failureConfirmed'] ?? false) === true,
                ],
                'link' => sprintf('%s/incidents/%d', rtrim($this->backOfficeUrl, '/'), (int) $incident->getId()),
                'firstname' => '',
                'locale' => $locale,
            ]);
        $email->getHeaders()->addTextHeader('X-Locked-In-Email', 'incident_reported');
        $email->getHeaders()->addTextHeader('X-Locked-In-Reservation', (string) $details['code']);

        $this->mailer->send($email);
    }

    /**
     * Active back-office users of the locker's company, and the support.
     *
     * @return list<Address>
     */
    private function backOfficeRecipients(Incident $incident): array
    {
        $company = $incident->getLocker()->getLockerBay()?->getCompany();
        $emails = [];
        if ($company !== null) {
            /** @var list<string> $emails */
            $emails = $this->entityManager->createQueryBuilder()
                ->select('u.email')
                ->from(User::class, 'u')
                ->andWhere('u.company = :company')
                ->andWhere('u.isDeleted = false')
                ->setParameter('company', $company)
                ->orderBy('u.id', 'ASC')
                ->getQuery()
                ->getSingleColumnResult();
        }
        if (trim($this->supportEmail) !== '') {
            $emails[] = trim($this->supportEmail);
        }

        return array_map(static fn (string $email) => new Address($email), array_values(array_unique(array_filter($emails))));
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
