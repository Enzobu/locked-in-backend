<?php

namespace App\Catalog\Domain\Exception;

/**
 * Raised when deleting a specification that lockers still use (#89).
 * Translated to HTTP 409 by the API layer.
 */
final class SpecificationInUse extends \DomainException
{
    public static function byLockers(string $name, int $lockers): self
    {
        return new self(sprintf('Specification "%s" is used by %d locker(s): give them another specification first.', $name, $lockers));
    }
}
