<?php

namespace App\Payment\Infrastructure\Api\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

final class ChangeCommissionInput
{
    // Basis points of the net sales including tax: 1500 = 15 %.
    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 10000)]
    public ?int $commissionRateBasisPoints = null;
}
