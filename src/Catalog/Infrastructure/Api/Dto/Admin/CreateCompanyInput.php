<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\CreateCompany\CreateCompanyCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/companies.
 */
final class CreateCompanyInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^\d{14}$/', message: 'The SIRET must be 14 digits.')]
    public ?string $siret = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^\d{9}$/', message: 'The SIREN must be 9 digits.')]
    public ?string $siren = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $ape = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $juridicForm = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 50)]
    public ?string $phone = null;

    #[Assert\NotNull]
    #[Assert\Valid]
    public ?CompanyAddressInput $address = null;

    public function toCommand(): CreateCompanyCommand
    {
        return new CreateCompanyCommand(
            name: trim((string) $this->name),
            siret: (string) $this->siret,
            siren: (string) $this->siren,
            ape: trim((string) $this->ape),
            juridicForm: trim((string) $this->juridicForm),
            phone: trim((string) $this->phone),
            address: ($this->address ?? throw new \LogicException('address must be validated first.'))->toAddressData(),
        );
    }
}
