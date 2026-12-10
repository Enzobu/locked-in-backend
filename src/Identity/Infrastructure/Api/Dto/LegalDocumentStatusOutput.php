<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\Legal\LegalDocumentStatus;
use App\Identity\Domain\Enum\LegalDocument;

/**
 * A legal document in force and the version the customer accepted.
 */
final class LegalDocumentStatusOutput
{
    public function __construct(
        public readonly LegalDocument $document,
        public readonly string $currentVersion,
        public readonly string $url,
        public readonly ?string $acceptedVersion,
        public readonly ?\DateTimeImmutable $acceptedAt,
        public readonly bool $upToDate,
    ) {
    }

    public static function fromStatus(LegalDocumentStatus $status): self
    {
        return new self(
            $status->current->document,
            $status->current->version,
            $status->current->url,
            $status->acceptedVersion,
            $status->acceptedAt,
            $status->isUpToDate(),
        );
    }
}
