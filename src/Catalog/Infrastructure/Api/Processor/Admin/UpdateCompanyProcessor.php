<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\UpdateCompany\UpdateCompany;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\UpdateCompanyInput;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminCompanyResource;
use App\Catalog\Infrastructure\Doctrine\Repository\CompanyRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PATCH /api/admin/companies/{id}.
 *
 * @implements ProcessorInterface<UpdateCompanyInput, AdminCompanyResource>
 */
final class UpdateCompanyProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly UpdateCompany $updateCompany,
    ) {
    }

    /**
     * @param UpdateCompanyInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminCompanyResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $company = ($id !== null ? $this->companies->findById($id) : null)
            ?? throw new NotFoundHttpException('Company not found.');

        $company = CatalogHttpErrors::call(fn () => ($this->updateCompany)($company, $data->toCommand()));

        return AdminCompanyResource::fromEntity($company);
    }
}
