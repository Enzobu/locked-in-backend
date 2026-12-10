<?php

namespace App\Payment\Infrastructure\Pdf;

use App\Payment\Domain\Entity\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Renders an invoice or a credit note as a PDF (#91), with dompdf (pure PHP:
 * no binary in the image), from templates/invoice/document.html.twig.
 *
 * The document is in French, whatever the customer's language: invoices
 * issued in France are written in French. Dates are shown in the display
 * time zone (APP_TIMEZONE). The PDF only reads the fields copied on the
 * document at issue time, so a document always renders the same way.
 */
final class InvoicePdfRenderer
{
    private const LOCALE = 'fr';

    public function __construct(
        private readonly Environment $twig,
        #[Autowire(env: 'APP_TIMEZONE')]
        private readonly string $timezone,
    ) {
    }

    public function render(Invoice $document): string
    {
        $html = $this->twig->render('invoice/document.html.twig', $this->context($document));

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->addInfo('Title', $this->title($document));
        $pdf->render();

        return (string) $pdf->output();
    }

    public function filename(Invoice $document): string
    {
        return $document->getNumber().'.pdf';
    }

    public function title(Invoice $document): string
    {
        return sprintf('%s %s', $document->isCreditNote() ? 'Avoir' : 'Facture', $document->getNumber());
    }

    /**
     * @return array<string, mixed>
     */
    private function context(Invoice $document): array
    {
        $currency = $document->getCurrency();
        $credited = $document->getCreditedInvoice();

        return [
            'title' => $this->title($document),
            'isCreditNote' => $document->isCreditNote(),
            'number' => $document->getNumber(),
            'issuedAt' => $this->date($document->getIssuedAt()),
            'seller' => $document->getSeller(),
            'buyer' => $document->getBuyer(),
            'reservationCode' => $document->getReservation()->getPublicCode(),
            'description' => $document->getDescription(),
            'serviceStartsAt' => $this->dateTime($document->getServiceStartsAt()),
            'serviceEndsAt' => $this->dateTime($document->getServiceEndsAt()),
            'vatRate' => rtrim(rtrim(number_format($document->getVatRateBasisPoints() / 100, 2, ',', ''), '0'), ','),
            'excludingTax' => $this->money($document->getAmountExcludingTaxCents(), $currency),
            'vat' => $this->money($document->getVatAmountCents(), $currency),
            'includingTax' => $this->money($document->getAmountIncludingTaxCents(), $currency),
            'creditedNumber' => $credited?->getNumber(),
            'creditedIssuedAt' => $credited !== null ? $this->date($credited->getIssuedAt()) : null,
        ];
    }

    private function date(\DateTimeImmutable $date): string
    {
        return $this->format($date, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE);
    }

    private function dateTime(\DateTimeImmutable $date): string
    {
        return $this->format($date, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT);
    }

    private function format(\DateTimeImmutable $date, int $dateType, int $timeType): string
    {
        $formatted = (new \IntlDateFormatter(self::LOCALE, $dateType, $timeType, $this->timezone))->format($date);

        return $formatted !== false ? $formatted : $date->format(\DATE_ATOM);
    }

    private function money(int $cents, string $currency): string
    {
        $formatted = (new \NumberFormatter(self::LOCALE, \NumberFormatter::CURRENCY))->formatCurrency($cents / 100, strtoupper($currency));

        return $formatted !== false ? $formatted : sprintf('%.2f %s', $cents / 100, strtoupper($currency));
    }
}
