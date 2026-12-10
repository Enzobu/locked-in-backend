<?php

namespace App\Payment\Infrastructure\Controller;

use App\Payment\Application\HandleDisputeEvent\HandleDisputeEvent;
use App\Payment\Application\HandleDisputeEvent\HandleDisputeEventCommand;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEvent;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEventCommand;
use App\Payment\Application\HandleRefundEvent\HandleRefundEvent;
use App\Payment\Application\HandleRefundEvent\HandleRefundEventCommand;
use App\Payment\Application\PaymentEventDeduplicator;
use App\Payment\Application\SyncInvoices\SyncInvoices;
use App\Payment\Infrastructure\Stripe\InvalidStripeWebhook;
use App\Payment\Infrastructure\Stripe\StripeWebhookVerifier;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe webhook: the only hand-written API controller left (#101).
 *
 * 1. Authenticates the request (StripeWebhookVerifier: signature and
 *    5-minute timestamp tolerance, #82).
 * 2. Handles each event once (PaymentEventDeduplicator, by event id): a
 *    redelivered event is acknowledged without being handled again.
 * 3. Delegates to HandlePaymentEvent (payment_intent.*), HandleRefundEvent
 *    (charge.refunded, refund.*, #76) or HandleDisputeEvent (charge.dispute.*).
 * 4. After a payment or refund event, issues the invoice or credit note the
 *    reservation is now due (#91), in a transaction of its own: an invoicing
 *    error is logged and never fails the event (app:invoices:sync issues the
 *    document later).
 *
 * Every authenticated event is acknowledged with 200 so Stripe stops retrying,
 * including events that are ignored or match no reservation. A handling
 * error answers 500, so Stripe delivers the event again. Error details are
 * logged, never returned.
 */
#[AsController]
final class StripeWebhookController
{
    private const PAYMENT_EVENTS = [
        HandlePaymentEvent::PAYMENT_SUCCEEDED,
        HandlePaymentEvent::PAYMENT_FAILED,
        HandlePaymentEvent::PAYMENT_CANCELED,
    ];

    public function __construct(
        private readonly StripeWebhookVerifier $verifier,
        private readonly PaymentEventDeduplicator $deduplicator,
        private readonly HandlePaymentEvent $handlePaymentEvent,
        private readonly HandleRefundEvent $handleRefundEvent,
        private readonly HandleDisputeEvent $handleDisputeEvent,
        private readonly SyncInvoices $invoices,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/stripe/webhook', name: 'api_stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $event = $this->verifier->verify($request->getContent(), $request->headers->get('Stripe-Signature'));
        } catch (InvalidStripeWebhook $e) {
            $this->logger->warning('Stripe webhook rejected: {error}', ['error' => $e->getMessage()]);

            return self::badRequest('Invalid webhook signature.');
        }

        $eventId = $event['id'] ?? null;
        $eventType = $event['type'] ?? null;
        $object = $event['data']['object'] ?? null;
        if (!is_string($eventId) || $eventId === '' || !is_string($eventType) || !is_array($object)) {
            return self::badRequest('Invalid webhook event format.');
        }

        $handler = $this->handler($eventType, $object);
        if ($handler === null) {
            return new JsonResponse(['received' => true, 'ignored' => true], Response::HTTP_OK);
        }
        if ($handler instanceof JsonResponse) {
            return $handler;
        }

        try {
            [$handled, $found] = $this->deduplicator->handleOnce($eventId, $eventType, $handler);
        } catch (\Throwable $e) {
            $this->logger->error('Stripe event {event} ({type}) could not be handled: {error}', [
                'event' => $eventId,
                'type' => $eventType,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return new JsonResponse(['message' => 'Webhook processing failed.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        if (!$handled) {
            return new JsonResponse(['received' => true, 'duplicate' => true], Response::HTTP_OK);
        }

        if ($found !== true) {
            $this->logger->notice('Stripe event {event} ({type}) matches no reservation.', ['event' => $eventId, 'type' => $eventType]);

            return new JsonResponse(['message' => 'Reservation not found for payment intent.'], Response::HTTP_OK);
        }

        $this->issueDocuments($eventType, $object, $eventId);

        return new JsonResponse(['received' => true], Response::HTTP_OK);
    }

    /**
     * The handling of the event: a callable returning whether a reservation
     * matched, a 400 response for a malformed event, or null for an ignored
     * event type.
     *
     * @param array<mixed> $object
     *
     * @return (callable(): bool)|JsonResponse|null
     */
    private function handler(string $eventType, array $object): callable|JsonResponse|null
    {
        if (in_array($eventType, self::PAYMENT_EVENTS, true)) {
            $command = $this->paymentCommand($eventType, $object);

            return $command instanceof JsonResponse ? $command : fn (): bool => ($this->handlePaymentEvent)($command);
        }

        if ($eventType === 'charge.refunded' || str_starts_with($eventType, 'refund.')) {
            $command = $this->refundCommand($eventType, $object);

            return $command instanceof JsonResponse ? $command : fn (): bool => ($this->handleRefundEvent)($command);
        }

        if (str_starts_with($eventType, 'charge.dispute.')) {
            $command = $this->disputeCommand($eventType, $object);

            return $command instanceof JsonResponse ? $command : fn (): bool => ($this->handleDisputeEvent)($command);
        }

        return null;
    }

    /**
     * @param array<mixed> $object a payment intent
     */
    private function paymentCommand(string $eventType, array $object): HandlePaymentEventCommand|JsonResponse
    {
        $paymentId = self::id($object['id'] ?? null);
        if ($paymentId === null) {
            return self::badRequest('Missing payment intent id.');
        }

        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $status = $object['status'] ?? null;
        // amount_received is the amount actually paid; amount the requested one.
        $amount = $object['amount_received'] ?? null;
        if (!is_int($amount) || $amount === 0) {
            $amount = $object['amount'] ?? null;
        }
        $currency = $object['currency'] ?? null;

        return new HandlePaymentEventCommand(
            eventType: $eventType,
            paymentId: $paymentId,
            paymentStatus: is_string($status) ? $status : null,
            flow: isset($metadata['flow']) && is_scalar($metadata['flow']) ? (string) $metadata['flow'] : null,
            reservationId: isset($metadata['reservation_id']) && is_numeric($metadata['reservation_id']) ? (int) $metadata['reservation_id'] : null,
            paymentMethodId: self::id($object['payment_method'] ?? null),
            amountCents: is_int($amount) ? $amount : null,
            currency: is_string($currency) ? $currency : null,
        );
    }

    /**
     * charge.refunded carries a charge (refunded amount, refunds list), the
     * refund.* events a refund.
     *
     * @param array<mixed> $object
     */
    private function refundCommand(string $eventType, array $object): HandleRefundEventCommand|JsonResponse
    {
        $paymentId = self::id($object['payment_intent'] ?? null);
        if ($paymentId === null) {
            return self::badRequest('Missing payment intent id.');
        }

        if ($eventType === 'charge.refunded') {
            $refunds = $object['refunds']['data'] ?? [];
            $lastRefund = is_array($refunds) && $refunds !== [] && is_array($refunds[0] ?? null) ? $refunds[0] : [];
            $amount = $object['amount_refunded'] ?? null;

            return new HandleRefundEventCommand(
                paymentId: $paymentId,
                refundStatus: is_string($lastRefund['status'] ?? null) ? $lastRefund['status'] : 'succeeded',
                refundId: self::id($lastRefund['id'] ?? null),
                amountCents: is_int($amount) ? $amount : null,
            );
        }

        $status = $object['status'] ?? null;

        // The amount of one refund is not the refunded total once a payment
        // has several (partial) refunds (#88): the total comes from
        // charge.refunded (amount_refunded), sent for every refund.
        return new HandleRefundEventCommand(
            paymentId: $paymentId,
            refundStatus: is_string($status) ? $status : null,
            refundId: self::id($object['id'] ?? null),
            amountCents: null,
        );
    }

    /**
     * @param array<mixed> $object a dispute
     */
    private function disputeCommand(string $eventType, array $object): HandleDisputeEventCommand|JsonResponse
    {
        $paymentId = self::id($object['payment_intent'] ?? null);
        if ($paymentId === null) {
            return self::badRequest('Missing payment intent id.');
        }

        $status = $object['status'] ?? null;
        $amount = $object['amount'] ?? null;

        return new HandleDisputeEventCommand(
            eventType: $eventType,
            paymentId: $paymentId,
            disputeStatus: is_string($status) ? $status : null,
            disputeId: self::id($object['id'] ?? null),
            amountCents: is_int($amount) ? $amount : null,
        );
    }

    /**
     * Issues the documents due once the event changed the reservation (#91).
     *
     * @param array<mixed> $object
     */
    private function issueDocuments(string $eventType, array $object, string $eventId): void
    {
        $isPayment = in_array($eventType, self::PAYMENT_EVENTS, true);
        if (!$isPayment && $eventType !== 'charge.refunded' && !str_starts_with($eventType, 'refund.')) {
            return;
        }

        $paymentId = self::id($isPayment ? ($object['id'] ?? null) : ($object['payment_intent'] ?? null));
        if ($paymentId === null) {
            return;
        }

        try {
            $this->invoices->forPayment($paymentId);
        } catch (\Throwable $e) {
            $this->logger->critical('Documents of payment {payment} could not be issued after event {event}: {error}', [
                'payment' => $paymentId,
                'event' => $eventId,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    private static function badRequest(string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], Response::HTTP_BAD_REQUEST);
    }

    /**
     * The id of a Stripe object, given as an id or as an expanded object.
     */
    private static function id(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
