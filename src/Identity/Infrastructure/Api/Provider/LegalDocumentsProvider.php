<?php

namespace App\Identity\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\Legal\LegalDocumentCatalog;
use App\Identity\Infrastructure\Api\Dto\LegalDocumentOutput;

/**
 * GET /api/legal/documents (public).
 *
 * @implements ProviderInterface<LegalDocumentOutput>
 */
final class LegalDocumentsProvider implements ProviderInterface
{
    public function __construct(
        private readonly LegalDocumentCatalog $catalog,
    ) {
    }

    /**
     * @return list<LegalDocumentOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return array_map(LegalDocumentOutput::fromCurrent(...), $this->catalog->all());
    }
}
