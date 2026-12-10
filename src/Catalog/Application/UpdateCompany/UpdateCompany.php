<?php

namespace App\Catalog\Application\UpdateCompany;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;

/**
 * Updates a company. Fields left null in the command are not touched; a new
 * address overwrites the company's address in place.
 */
final class UpdateCompany
{
    public function __construct(
        private readonly CompanyRepositoryInterface $companies,
    ) {
    }

    /**
     * @throws DuplicateCatalogEntry
     */
    public function __invoke(Company $company, UpdateCompanyCommand $command): Company
    {
        if ($command->name !== null) {
            $company->setName($command->name);
        }
        if ($command->siret !== null) {
            $company->setSiret($command->siret);
        }
        if ($command->siren !== null) {
            $company->setSiren($command->siren);
        }
        if ($command->ape !== null) {
            $company->setApe($command->ape);
        }
        if ($command->juridicForm !== null) {
            $company->setJuridicForm($command->juridicForm);
        }
        if ($command->phone !== null) {
            $company->setPhone($command->phone);
        }
        if ($command->address !== null) {
            $address = $company->getAddress();
            $company->setAddress($address !== null ? $command->address->applyTo($address) : $command->address->toAddress());
        }

        $this->companies->save($company);

        return $company;
    }
}
