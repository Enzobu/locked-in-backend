<?php

namespace App\Identity\Application\Legal;

/**
 * A legal document in force and what the customer accepted of it.
 */
final readonly class LegalDocumentStatus
{
    public function __construct(
        public CurrentLegalDocument $current,
        // Latest version accepted by the customer; null when never accepted.
        public ?string $acceptedVersion,
        public ?\DateTimeImmutable $acceptedAt,
    ) {
    }

    public function isUpToDate(): bool
    {
        return $this->acceptedVersion === $this->current->version;
    }
}
