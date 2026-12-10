<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\DeleteCustomerAccount\DeleteCustomerAccountCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of DELETE /api/customers/me: the current password confirms the deletion.
 */
final class DeleteCustomerAccountInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 4096)]
    public ?string $password = null;

    public function toCommand(): DeleteCustomerAccountCommand
    {
        return new DeleteCustomerAccountCommand((string) $this->password);
    }
}
