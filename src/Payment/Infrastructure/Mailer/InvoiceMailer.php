<?php

namespace App\Payment\Infrastructure\Mailer;

use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Port\InvoiceMailerInterface;
use App\Payment\Infrastructure\Pdf\InvoicePdfRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Symfony Mailer adapter of the invoice emails (#91), same model as the
 * Booking emails (BookingMailer): templates/email/payment/invoice.*.twig,
 * texts in translations/emails.<locale>.yaml, the customer's language, a
 * context of scalars only, sent through the async Messenger transport.
 *
 * The PDF (in French, see InvoicePdfRenderer) is attached. Headers:
 * X-Locked-In-Email (invoice_issued or credit_note_issued) and
 * X-Locked-In-Invoice (the document number).
 */
final class InvoiceMailer implements InvoiceMailerInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly InvoicePdfRenderer $renderer,
        #[Autowire(env: 'APP_TIMEZONE')]
        private readonly string $timezone,
    ) {
    }

    public function send(Invoice $invoice): void
    {
        $customer = $invoice->getCustomer();
        $locale = $customer->getLocale();
        $kind = $invoice->isCreditNote() ? 'credit_note_issued' : 'invoice_issued';

        $email = (new TemplatedEmail())
            ->to(new Address((string) $customer->getEmail()))
            ->subject($this->translator->trans($kind.'.subject', ['%number%' => $invoice->getNumber()], 'emails', $locale))
            ->locale($locale)
            ->htmlTemplate('email/payment/invoice.html.twig')
            ->textTemplate('email/payment/invoice.txt.twig')
            ->context([
                'kind' => $kind,
                'document' => [
                    'number' => $invoice->getNumber(),
                    'issuedAt' => $this->date($invoice->getIssuedAt(), $locale),
                    'reservationCode' => (string) $invoice->getReservation()->getPublicCode(),
                    'amount' => $this->money($invoice->getAmountIncludingTaxCents(), $invoice->getCurrency(), $locale),
                    'creditedNumber' => (string) $invoice->getCreditedInvoice()?->getNumber(),
                ],
                'firstname' => $customer->getFirstname(),
                'locale' => $locale,
            ])
            ->attach($this->renderer->render($invoice), $this->renderer->filename($invoice), 'application/pdf');
        $email->getHeaders()->addTextHeader('X-Locked-In-Email', $kind);
        $email->getHeaders()->addTextHeader('X-Locked-In-Invoice', $invoice->getNumber());

        $this->mailer->send($email);
    }

    private function date(\DateTimeImmutable $date, string $locale): string
    {
        $formatted = (new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $this->timezone))->format($date);

        return $formatted !== false ? $formatted : $date->format('Y-m-d');
    }

    private function money(int $cents, string $currency, string $locale): string
    {
        $formatted = (new \NumberFormatter($locale, \NumberFormatter::CURRENCY))->formatCurrency($cents / 100, strtoupper($currency));

        return $formatted !== false ? $formatted : sprintf('%.2f %s', $cents / 100, strtoupper($currency));
    }
}
