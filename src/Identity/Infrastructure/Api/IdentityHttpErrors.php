<?php

namespace App\Identity\Infrastructure\Api;

use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Identity\Domain\Exception\CannotDeactivateOwnAccount;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Translates the business exceptions raised by the admin Identity use cases into HTTP errors.
 */
final class IdentityHttpErrors
{
    /**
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
        } catch (EmailAlreadyInUse|CannotDeactivateOwnAccount|CustomerAnonymized $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        } catch (UnknownCatalogReference $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }
}
