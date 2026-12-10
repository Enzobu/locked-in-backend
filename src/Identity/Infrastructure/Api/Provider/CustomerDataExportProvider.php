<?php

namespace App\Identity\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\ExportCustomerData\ExportCustomerData;
use App\Identity\Infrastructure\Api\Dto\CustomerDataExportOutput;
use App\Identity\Infrastructure\Security\CurrentCustomer;

/**
 * GET /api/customers/me/export: the authenticated customer's own data only.
 *
 * @implements ProviderInterface<CustomerDataExportOutput>
 */
final class CustomerDataExportProvider implements ProviderInterface
{
    public function __construct(
        private readonly ExportCustomerData $exportCustomerData,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CustomerDataExportOutput
    {
        return CustomerDataExportOutput::fromExport(($this->exportCustomerData)($this->currentCustomer->get()));
    }
}
