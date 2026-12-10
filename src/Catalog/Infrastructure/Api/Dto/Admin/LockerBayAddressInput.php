<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\LockerBayAddress;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Where the lockers of a bay are (#94), in the admin payloads.
 */
final class LockerBayAddressInput
{
    #[Assert\Length(max: 20)]
    public ?string $number = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $street = null;

    #[Assert\Length(max: 20)]
    public ?string $postalCode = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $city = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $country = null;

    #[Assert\Length(max: 255)]
    public ?string $complement = null;

    public function toAddress(): LockerBayAddress
    {
        return new LockerBayAddress(
            number: self::optional($this->number),
            street: trim((string) $this->street),
            postalCode: self::optional($this->postalCode),
            city: trim((string) $this->city),
            country: trim((string) $this->country),
            complement: self::optional($this->complement),
        );
    }

    private static function optional(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
