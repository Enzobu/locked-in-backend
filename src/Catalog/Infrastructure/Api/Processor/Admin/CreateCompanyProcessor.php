<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\CreateCompany\CreateCompany;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\CreateCompanyInput;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminCompanyResource;

/**
 * POST /api/admin/companies.
 *
 * @implements ProcessorInterface<CreateCompanyInput, AdminCompanyResource>
 */
final class CreateCompanyProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CreateCompany $createCompany,
    ) {
    }

    /**
     * @param CreateCompanyInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminCompanyResource
    {
        $company = CatalogHttpErrors::call(fn () => ($this->createCompany)($data->toCommand()));

        return AdminCompanyResource::fromEntity($company);
    }
}
