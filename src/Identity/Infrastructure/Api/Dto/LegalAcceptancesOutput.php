<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\Legal\LegalDocumentStatus;

/**
 * Response of GET and POST /api/customers/me/legal-acceptances.
 */
final class LegalAcceptancesOutput
{
    /**
     * @param list<LegalDocumentStatusOutput> $documents
     */
    public function __construct(
        // True when every document is accepted in its current version: the customer can book.
        public readonly bool $upToDate,
        public readonly array $documents,
    ) {
    }

    /**
     * @param list<LegalDocumentStatus> $statuses
     */
    public static function fromStatuses(array $statuses): self
    {
        $documents = array_map(LegalDocumentStatusOutput::fromStatus(...), $statuses);

        return new self(
            upToDate: array_filter($documents, static fn (LegalDocumentStatusOutput $document): bool => !$document->upToDate) === [],
            documents: $documents,
        );
    }
}
