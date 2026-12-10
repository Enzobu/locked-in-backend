<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Domain\Entity\LegalAcceptance;

/**
 * An accepted version of a legal document in the data export (#92).
 */
final class ExportedLegalAcceptanceOutput
{
    public function __construct(
        public readonly string $document,
        public readonly string $version,
        public readonly \DateTimeImmutable $acceptedAt,
    ) {
    }

    public static function fromEntity(LegalAcceptance $acceptance): self
    {
        return new self(
            document: $acceptance->getDocument()->value,
            version: $acceptance->getVersion(),
            acceptedAt: $acceptance->getAcceptedAt(),
        );
    }
}
