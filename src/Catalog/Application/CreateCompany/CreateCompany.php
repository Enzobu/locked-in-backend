<?php

namespace App\Catalog\Application\CreateCompany;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;

/**
 * Creates a company with its postal address.
 */
final class CreateCompany
{
    public function __construct(
        private readonly CompanyRepositoryInterface $companies,
    ) {
    }

    /**
     * @throws DuplicateCatalogEntry
     */
    public function __invoke(CreateCompanyCommand $command): Company
    {
        $company = (new Company())
            ->setName($command->name)
            ->setSiret($command->siret)
            ->setSiren($command->siren)
            ->setApe($command->ape)
            ->setJuridicForm($command->juridicForm)
            ->setPhone($command->phone)
            ->setAddress($command->address->toAddress());

        $this->companies->save($company);

        return $company;
    }
}
