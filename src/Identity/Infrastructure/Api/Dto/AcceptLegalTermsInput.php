<?php

namespace App\Identity\Infrastructure\Api\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/customers/me/legal-acceptances: the version of each
 * document the app displayed, e.g. {"acceptedVersions": {"terms_of_service":
 * "2026-12-11", "terms_of_sale": "2026-12-11", "privacy_policy": "2026-12-11"}}.
 */
final class AcceptLegalTermsInput
{
    /** @var array<string, string>|null */
    #[Assert\NotBlank(message: 'acceptedVersions is required.')]
    #[Assert\All([new Assert\Type('string')])]
    public ?array $acceptedVersions = null;
}
