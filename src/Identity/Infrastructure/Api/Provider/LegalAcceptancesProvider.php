<?php

namespace App\Identity\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Infrastructure\Api\Dto\LegalAcceptancesOutput;
use App\Identity\Infrastructure\Security\CurrentCustomer;

/**
 * GET /api/customers/me/legal-acceptances.
 *
 * @implements ProviderInterface<LegalAcceptancesOutput>
 */
final class LegalAcceptancesProvider implements ProviderInterface
{
    public function __construct(
        private readonly LegalTerms $legalTerms,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): LegalAcceptancesOutput
    {
        return LegalAcceptancesOutput::fromStatuses($this->legalTerms->status($this->currentCustomer->get()));
    }
}
