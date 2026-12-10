<?php

namespace App\Identity\Application\Legal;

use App\Identity\Domain\Enum\LegalDocument;

/**
 * The legal documents in force (#92), from the app.legal_documents parameter
 * (config/services.yaml): a version (publication date) and a URL each.
 */
final class LegalDocumentCatalog
{
    /** @var array<value-of<LegalDocument>, CurrentLegalDocument> */
    private array $documents = [];

    /**
     * @param array<string, array{version: string, url: string}> $documents
     */
    public function __construct(array $documents)
    {
        foreach (LegalDocument::cases() as $document) {
            $config = $documents[$document->value] ?? throw new \LogicException(sprintf('The legal document "%s" has no version configured.', $document->value));
            $this->documents[$document->value] = new CurrentLegalDocument($document, $config['version'], $config['url']);
        }
    }

    /**
     * @return list<CurrentLegalDocument>
     */
    public function all(): array
    {
        return array_values($this->documents);
    }

    public function get(LegalDocument $document): CurrentLegalDocument
    {
        return $this->documents[$document->value];
    }
}
