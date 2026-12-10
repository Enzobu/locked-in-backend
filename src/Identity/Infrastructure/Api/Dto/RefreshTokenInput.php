<?php

namespace App\Identity\Infrastructure\Api\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of the refresh and logout endpoints.
 */
final class RefreshTokenInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $refreshToken = null;
}
