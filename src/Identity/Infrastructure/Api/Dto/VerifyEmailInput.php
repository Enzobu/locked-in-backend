<?php

namespace App\Identity\Infrastructure\Api\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/register/verify and POST /api/customers/me/email/confirm:
 * the token of the link sent by email.
 */
final class VerifyEmailInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $token = null;
}
