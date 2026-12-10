<?php

namespace App\Notification\Infrastructure\Api\Dto;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Application\RegisterPushDevice\RegisterPushDeviceCommand;
use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Enum\PushPlatform;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/push-devices.
 */
final class RegisterPushDeviceInput
{
    // FCM tokens are opaque; only the characters they use are accepted (no "/" since it goes in the DELETE URL).
    #[Assert\NotBlank]
    #[Assert\Length(max: PushDevice::TOKEN_MAX_LENGTH)]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9:_\-.]+$/', message: 'This is not a valid push token.')]
    public ?string $token = null;

    #[Assert\NotBlank]
    #[Assert\Choice(callback: [self::class, 'platforms'])]
    public ?string $platform = null;

    /**
     * @return list<string>
     */
    public static function platforms(): array
    {
        return array_map(static fn (PushPlatform $platform): string => $platform->value, PushPlatform::cases());
    }

    public function toCommand(Customer $customer): RegisterPushDeviceCommand
    {
        return new RegisterPushDeviceCommand($customer, (string) $this->token, PushPlatform::from((string) $this->platform));
    }
}
