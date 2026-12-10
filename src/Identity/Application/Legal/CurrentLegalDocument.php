<?php

namespace App\Identity\Application\Legal;

use App\Identity\Domain\Enum\LegalDocument;

/**
 * A legal document in force: its version and the URL of its text.
 */
final readonly class CurrentLegalDocument
{
    public function __construct(
        public LegalDocument $document,
        public string $version,
        public string $url,
    ) {
    }
}
