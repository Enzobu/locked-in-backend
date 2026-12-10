<?php

namespace App\Catalog\Application\UpdateCompany;

use App\Identity\Application\AddressData;

/**
 * Partial update: a null field is left unchanged.
 */
final readonly class UpdateCompanyCommand
{
    public function __construct(
        public ?string $name = null,
        public ?string $siret = null,
        public ?string $siren = null,
        public ?string $ape = null,
        public ?string $juridicForm = null,
        public ?string $phone = null,
        public ?AddressData $address = null,
    ) {
    }
}
