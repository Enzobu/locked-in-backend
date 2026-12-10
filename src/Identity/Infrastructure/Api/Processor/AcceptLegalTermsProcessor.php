<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Domain\Exception\InvalidLegalAcceptance;
use App\Identity\Infrastructure\Api\Dto\AcceptLegalTermsInput;
use App\Identity\Infrastructure\Api\Dto\LegalAcceptancesOutput;
use App\Identity\Infrastructure\Security\CurrentCustomer;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * POST /api/customers/me/legal-acceptances.
 *
 * @implements ProcessorInterface<AcceptLegalTermsInput, LegalAcceptancesOutput>
 */
final class AcceptLegalTermsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly LegalTerms $legalTerms,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param AcceptLegalTermsInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): LegalAcceptancesOutput
    {
        $customer = $this->currentCustomer->get();

        try {
            $this->legalTerms->accept($customer, $data->acceptedVersions ?? [], new \DateTimeImmutable());
        } catch (InvalidLegalAcceptance $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return LegalAcceptancesOutput::fromStatuses($this->legalTerms->status($customer));
    }
}
