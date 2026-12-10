<?php

namespace App\Payment\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Domain\Exception\BookingConflict;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\OutstandingOvertimeDue;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\LegalTermsNotAccepted;
use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntent;
use App\Payment\Domain\Exception\InvalidPaymentAmount;
use App\Payment\Domain\Exception\MissingPaymentConsent;
use App\Payment\Domain\Exception\PaymentInitiationFailed;
use App\Payment\Infrastructure\Api\Dto\CreatePaymentIntentInput;
use App\Payment\Infrastructure\Api\Dto\PaymentIntentOutput;
use App\Shared\Infrastructure\Api\ResponseStatus;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * POST /api/payments/intents.
 *
 * @implements ProcessorInterface<CreatePaymentIntentInput, PaymentIntentOutput>
 */
final class CreatePaymentIntentProcessor implements ProcessorInterface
{
    private const RETRY_AFTER_SECONDS = 30;

    public function __construct(
        private readonly CreatePaymentIntent $createPaymentIntent,
        private readonly Security $security,
    ) {
    }

    /**
     * @param CreatePaymentIntentInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PaymentIntentOutput
    {
        $customer = $this->security->getUser();
        if (!$customer instanceof Customer) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized.');
        }

        try {
            $command = $data->toCommand($customer) ?? throw new LockerNotFound();
            $result = ($this->createPaymentIntent)($command);
        } catch (LockerNotFound|InvalidPaymentAmount $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        } catch (PaymentInitiationFailed $e) {
            // Generic message: the provider's error is in the logs only (#83).
            if ($e->isProviderUnavailable()) {
                throw new ServiceUnavailableHttpException(self::RETRY_AFTER_SECONDS, 'The payment service is temporarily unavailable. Please retry.', $e);
            }

            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'The payment could not be created.', $e);
        } catch (LegalTermsNotAccepted $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        } catch (InvalidBookingWindow|MissingPaymentConsent $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        } catch (BookingConflict $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        } catch (OutstandingOvertimeDue $e) {
            throw new HttpException(Response::HTTP_PAYMENT_REQUIRED, $e->getMessage(), $e);
        }

        $request = $context['request'] ?? null;
        if ($result->reused && $request instanceof Request) {
            ResponseStatus::override($request, Response::HTTP_OK);
        }

        return PaymentIntentOutput::fromResult($result);
    }
}
