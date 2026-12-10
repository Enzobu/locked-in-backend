<?php

namespace App\Payment\Application\Invoicing;

use App\Payment\Domain\Service\VatRate;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Seller identity and VAT rate printed on the invoices (#91): the seller
 * comes from the environment (INVOICE_SELLER_*, see docs/invoicing.md), the
 * rate from VatRate.
 *
 * The platform is the seller of every reservation (decision of #91/#98).
 */
final class InvoicingSettings
{
    public function __construct(
        #[Autowire(env: 'INVOICE_SELLER_NAME')]
        private readonly string $name,
        // Legal form and share capital: "SAS au capital de 10 000 €".
        #[Autowire(env: 'INVOICE_SELLER_LEGAL_STATUS')]
        private readonly string $legalStatus,
        #[Autowire(env: 'INVOICE_SELLER_ADDRESS')]
        private readonly string $address,
        #[Autowire(env: 'INVOICE_SELLER_SIREN')]
        private readonly string $siren,
        // Registration: "RCS Paris 123 456 789".
        #[Autowire(env: 'INVOICE_SELLER_REGISTRATION')]
        private readonly string $registration,
        #[Autowire(env: 'INVOICE_SELLER_VAT_NUMBER')]
        private readonly string $vatNumber,
        #[Autowire(env: 'INVOICE_SELLER_EMAIL')]
        private readonly string $email,
        #[Autowire(env: 'APP_TIMEZONE')]
        private readonly string $timezone,
    ) {
    }

    /**
     * Seller mentions copied on each document.
     *
     * @return array<string, string>
     */
    public function seller(): array
    {
        return [
            'name' => $this->name,
            'legalStatus' => $this->legalStatus,
            'address' => $this->address,
            'siren' => $this->siren,
            'registration' => $this->registration,
            'vatNumber' => $this->vatNumber,
            'email' => $this->email,
        ];
    }

    public function vatRateBasisPoints(): int
    {
        return VatRate::LOCKER_RENTAL;
    }

    public function timezone(): \DateTimeZone
    {
        return new \DateTimeZone($this->timezone);
    }
}
