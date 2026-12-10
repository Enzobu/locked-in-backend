<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\UpdateCompany\UpdateCompanyCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/admin/companies/{id}. An absent or null field is left unchanged.
 */
final class UpdateCompanyInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    #[Assert\Regex(pattern: '/^\d{14}$/', message: 'The SIRET must be 14 digits.')]
    public ?string $siret = null;

    #[Assert\Regex(pattern: '/^\d{9}$/', message: 'The SIREN must be 9 digits.')]
    public ?string $siren = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $ape = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $juridicForm = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 50)]
    public ?string $phone = null;

    #[Assert\Valid]
    public ?CompanyAddressInput $address = null;

    public function toCommand(): UpdateCompanyCommand
    {
        return new UpdateCompanyCommand(
            name: $this->name !== null ? trim($this->name) : null,
            siret: $this->siret,
            siren: $this->siren,
            ape: $this->ape !== null ? trim($this->ape) : null,
            juridicForm: $this->juridicForm !== null ? trim($this->juridicForm) : null,
            phone: $this->phone !== null ? trim($this->phone) : null,
            address: $this->address?->toAddressData(),
        );
    }
}
