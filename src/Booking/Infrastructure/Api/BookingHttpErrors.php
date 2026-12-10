<?php

namespace App\Booking\Infrastructure\Api;

use App\Booking\Domain\Exception\BookingConflict;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\ReservationAccessDenied;
use App\Booking\Domain\Exception\ReservationNotFound;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Translates the Booking business exceptions into HTTP errors.
 */
final class BookingHttpErrors
{
    /**
     * @return HttpException|null null when the exception is not a Booking one
     */
    public static function translate(\Throwable $e): ?HttpException
    {
        return match (true) {
            $e instanceof InvalidBookingWindow => new UnprocessableEntityHttpException($e->getMessage(), $e),
            $e instanceof BookingConflict => new ConflictHttpException($e->getMessage(), $e),
            $e instanceof LockerNotFound => new BadRequestHttpException($e->getMessage(), $e),
            $e instanceof ReservationNotFound => new NotFoundHttpException($e->getMessage(), $e),
            $e instanceof ReservationAccessDenied => new AccessDeniedHttpException($e->getMessage(), $e),
            default => null,
        };
    }
}
