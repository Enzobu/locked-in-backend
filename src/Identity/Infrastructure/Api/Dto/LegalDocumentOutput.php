<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\Legal\CurrentLegalDocument;
use App\Identity\Domain\Enum\LegalDocument;

/**
 * A legal document in force (GET /api/legal/documents).
 */
final class LegalDocumentOutput
{
    public function __construct(
        public readonly LegalDocument $document,
        public readonly string $version,
        public readonly string $url,
    ) {
    }

    public static function fromCurrent(CurrentLegalDocument $current): self
    {
        return new self($current->document, $current->version, $current->url);
    }
}
