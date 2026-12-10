<?php

namespace App\Identity\Infrastructure\Api\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of the public endpoints that send a link by email (forgotten password,
 * new verification link): only the address.
 */
final class AccountEmailInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(max: 255, normalizer: 'trim')]
    public ?string $email = null;
}
