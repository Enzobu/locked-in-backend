<?php

declare(strict_types=1);

namespace App\Device\Domain\Exception;

/**
 * A remote opening by a back-office user needs a reason (#89). Translated to
 * HTTP 422.
 */
final class MissingOpeningReason extends \DomainException
{
    public static function create(int $min, int $max): self
    {
        return new self(\sprintf('A remote opening needs a reason of %d to %d characters.', $min, $max));
    }
}
