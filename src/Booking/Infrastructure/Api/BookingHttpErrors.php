<?php

namespace App\Booking\Infrastructure\Api;

use App\Booking\Domain\Exception\BookingConflict;
use App\Booking\Domain\Exception\IncidentNotFound;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\RefundFailed;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\OutstandingOvertimeDue;
use App\Booking\Domain\Exception\OvertimePaymentUnavailable;
use App\Booking\Domain\Exception\ReservationAccessDenied;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Exception\ReservationNotOpenable;
use App\Booking\Domain\Exception\TooManyOpeningAttempts;
use App\Device\Domain\Enum\LockerCommandOutcome;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Translates the Booking business exceptions into HTTP errors.
 */
final class BookingHttpErrors
{
    /**
     * Runs a use case and translates its business exception.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public static function call(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (\DomainException $e) {
            throw self::translate($e) ?? $e;
        }
    }

    /**
     * @return HttpException|null null when the exception is not a Booking one
     */
    public static function translate(\Throwable $e): ?HttpException
    {
        return match (true) {
            $e instanceof InvalidBookingWindow, $e instanceof InvalidRefundAmount => new UnprocessableEntityHttpException($e->getMessage(), $e),
            $e instanceof RefundFailed => $e->providerUnavailable
                ? new ServiceUnavailableHttpException(30, $e->getMessage(), $e)
                : new HttpException(Response::HTTP_BAD_GATEWAY, $e->getMessage(), $e),
            $e instanceof IncidentNotFound => new NotFoundHttpException($e->getMessage(), $e),
            $e instanceof BookingConflict => new ConflictHttpException($e->getMessage(), $e),
            $e instanceof LockerNotFound => new BadRequestHttpException($e->getMessage(), $e),
            $e instanceof OutstandingOvertimeDue => new HttpException(Response::HTTP_PAYMENT_REQUIRED, $e->getMessage(), $e),
            $e instanceof OvertimePaymentUnavailable => new ServiceUnavailableHttpException(null, $e->getMessage(), $e),
            $e instanceof ReservationNotFound => new NotFoundHttpException($e->getMessage(), $e),
            $e instanceof ReservationAccessDenied, $e instanceof ReservationNotOpenable => new AccessDeniedHttpException($e->getMessage(), $e),
            $e instanceof TooManyOpeningAttempts => new TooManyRequestsHttpException(
                max(1, $e->retryAfter->getTimestamp() - time()),
                $e->getMessage(),
                $e,
            ),
            default => null,
        };
    }

    /**
     * The error for a locker command that did not open the door, null on success.
     */
    public static function lockerCommand(LockerCommandOutcome $outcome): ?HttpException
    {
        return match ($outcome) {
            LockerCommandOutcome::OPENED, LockerCommandOutcome::ALREADY_OPEN => null,
            LockerCommandOutcome::TIMEOUT => new HttpException(Response::HTTP_GATEWAY_TIMEOUT, 'The locker did not answer in time.'),
            LockerCommandOutcome::FAILED => new HttpException(Response::HTTP_BAD_GATEWAY, 'The locker could not be opened.'),
        };
    }
}
