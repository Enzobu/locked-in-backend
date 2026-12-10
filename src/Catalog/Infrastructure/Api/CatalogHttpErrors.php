<?php

namespace App\Catalog\Infrastructure\Api;

use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;
use App\Catalog\Domain\Exception\InvalidDurationRange;
use App\Catalog\Domain\Exception\SpecificationInUse;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Translates the Catalog business exceptions into HTTP errors.
 */
final class CatalogHttpErrors
{
    /**
     * Runs a use case and rethrows its business exceptions as HTTP errors.
     *
     * @template T
     *
     * @param callable(): T $useCase
     *
     * @return T
     */
    public static function call(callable $useCase): mixed
    {
        try {
            return $useCase();
        } catch (\DomainException $e) {
            throw self::translate($e) ?? $e;
        }
    }

    public static function translate(\Throwable $e): ?HttpException
    {
        return match (true) {
            $e instanceof DuplicateCatalogEntry,
            $e instanceof SpecificationInUse => new ConflictHttpException($e->getMessage(), $e),
            $e instanceof UnknownCatalogReference,
            $e instanceof InvalidAvailabilityWindow,
            $e instanceof InvalidDurationRange => new UnprocessableEntityHttpException($e->getMessage(), $e),
            default => null,
        };
    }
}
