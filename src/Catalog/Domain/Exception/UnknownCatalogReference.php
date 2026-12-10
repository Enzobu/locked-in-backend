<?php

namespace App\Catalog\Domain\Exception;

/**
 * Raised when a command references a company, locker bay or specification that
 * does not exist. Translated to HTTP 422 by the API layer.
 */
final class UnknownCatalogReference extends \DomainException
{
    public static function of(string $kind, int $id): self
    {
        return new self(sprintf('%s %d does not exist.', $kind, $id));
    }
}
