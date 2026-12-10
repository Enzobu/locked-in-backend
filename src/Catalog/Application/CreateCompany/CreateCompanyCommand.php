<?php

namespace App\Catalog\Application\CreateCompany;

use App\Identity\Application\AddressData;

final readonly class CreateCompanyCommand
{
    public function __construct(
        public string $name,
        public string $siret,
        public string $siren,
        public string $ape,
        public string $juridicForm,
        public string $phone,
        public AddressData $address,
    ) {
    }
}
