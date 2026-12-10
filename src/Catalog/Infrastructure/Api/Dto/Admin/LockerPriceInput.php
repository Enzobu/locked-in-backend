<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\UpdateLocker\UpdateLockerCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PUT /api/admin/lockers/{id}/price. Prices are integers in cents:
 * amounts typed in euros are no longer parsed by the server (#108).
 */
final class LockerPriceInput
{
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $priceCents = null;

    public function toCommand(): UpdateLockerCommand
    {
        return new UpdateLockerCommand(priceCents: (int) $this->priceCents);
    }
}
