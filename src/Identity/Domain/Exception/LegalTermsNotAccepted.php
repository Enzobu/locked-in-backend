<?php

namespace App\Identity\Domain\Exception;

use App\Identity\Domain\Enum\LegalDocument;

/**
 * The customer has not accepted the current version of every legal document
 * (a new version was published since their last acceptance). Booking is
 * refused until they accept it. Translated to HTTP 403.
 */
final class LegalTermsNotAccepted extends \DomainException
{
    /**
     * @param list<LegalDocument> $pending
     */
    public function __construct(
        public readonly array $pending,
    ) {
        parent::__construct(sprintf(
            'Accept the current legal terms first (POST /api/customers/me/legal-acceptances): %s.',
            implode(', ', array_map(static fn (LegalDocument $document): string => $document->value, $pending)),
        ));
    }
}
