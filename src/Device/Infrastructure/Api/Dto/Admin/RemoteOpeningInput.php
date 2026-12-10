<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Device\Application\OpenLockerRemotely\OpenLockerRemotely;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/lockers/{id}/open (#89).
 */
final class RemoteOpeningInput
{
    // Why the locker is opened: customer stuck, maintenance… Kept on the action.
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(min: OpenLockerRemotely::REASON_MIN_LENGTH, max: OpenLockerRemotely::REASON_MAX_LENGTH, normalizer: 'trim')]
    public ?string $reason = null;
}
