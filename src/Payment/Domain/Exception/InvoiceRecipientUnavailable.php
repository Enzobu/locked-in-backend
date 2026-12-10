<?php

namespace App\Payment\Domain\Exception;

/**
 * The document cannot be emailed: its customer is anonymized (#66), there is
 * no address left to send it to.
 */
final class InvoiceRecipientUnavailable extends \DomainException
{
    public static function anonymized(string $number): self
    {
        return new self(sprintf('Document %s cannot be emailed: the customer account is anonymized.', $number));
    }
}
