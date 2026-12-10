<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api;

use App\Device\Domain\Exception\DeviceIdentifierTaken;
use App\Device\Domain\Exception\DeviceInUse;
use App\Device\Domain\Exception\InvalidDoorWiring;
use App\Device\Domain\Exception\MissingOpeningReason;
use App\Device\Domain\Exception\UnknownDeviceReference;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Translates the Device business exceptions into HTTP errors.
 */
final class DeviceHttpErrors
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
        } catch (\DomainException $e) {
            throw self::translate($e) ?? $e;
        }
    }

    public static function translate(\Throwable $e): ?HttpException
    {
        return match (true) {
            $e instanceof DeviceIdentifierTaken,
            $e instanceof DeviceInUse => new ConflictHttpException($e->getMessage(), $e),
            $e instanceof InvalidDoorWiring && $e->reason === InvalidDoorWiring::CHANNEL_TAKEN => new ConflictHttpException($e->getMessage(), $e),
            $e instanceof InvalidDoorWiring,
            $e instanceof MissingOpeningReason,
            $e instanceof UnknownDeviceReference => new UnprocessableEntityHttpException($e->getMessage(), $e),
            default => null,
        };
    }
}
