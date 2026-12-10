<?php

namespace App\Catalog\Domain\Exception;

/**
 * Raised when a unique business key is already taken: company SIRET or SIREN,
 * bay name inside a company, locker number inside a bay, specification name.
 * Translated to HTTP 409 by the API layer.
 */
final class DuplicateCatalogEntry extends \DomainException
{
    public static function company(?\Throwable $previous = null): self
    {
        return new self('A company already exists with this SIRET or SIREN.', 0, $previous);
    }

    public static function lockerBay(?\Throwable $previous = null): self
    {
        return new self('This company already has a locker bay with this name.', 0, $previous);
    }

    public static function locker(?\Throwable $previous = null): self
    {
        return new self('This locker bay already has a locker with this number.', 0, $previous);
    }

    public static function specification(?\Throwable $previous = null): self
    {
        return new self('A specification already exists with this name.', 0, $previous);
    }
}
