<?php

namespace App\Payment\Infrastructure\Controller;

use App\Payment\Application\HandlePaymentEvent\HandlePaymentEvent;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEventCommand;
use App\Payment\Application\HandleRefundEvent\HandleRefundEvent;
use App\Payment\Application\HandleRefundEvent\HandleRefundEventCommand;
use App\Payment\Infrastructure\Stripe\StripeClient;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe webhook: the only hand-written API controller left (#101). It checks
 * the signature, reads the event and delegates to HandlePaymentEvent
 * (payment_intent.*) or HandleRefundEvent (charge.refunded, refund.*, #76).
 *
 * Every authenticated event is acknowledged with 200 so Stripe stops retrying,
 * including events that are ignored or match no reservation.
 */
#[AsController]
final class StripeWebhookController
{
    public function __construct(
        private readonly StripeClient $stripeClient,
        private readonly HandlePaymentEvent $handlePaymentEvent,
        private readonly HandleRefundEvent $handleRefundEvent,
    ) {
    }

    #[Route('/api/stripe/webhook', name: 'api_stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $event = $this->stripeClient->verifyAndDecodeWebhook($request->getContent(), $request->headers->get('Stripe-Signature'));
        } catch (\Throwable $e) {
            return new JsonResponse(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $eventType = $event['type'] ?? null;
        $object = $event['data']['object'] ?? null;
        if (!is_string($eventType) || !is_array($object)) {
            return new JsonResponse(['message' => 'Invalid webhook event format.'], Response::HTTP_BAD_REQUEST);
        }

        if ($eventType === 'charge.refunded' || str_starts_with($eventType, 'refund.')) {
            return $this->refundEvent($eventType, $object);
        }

        $paymentId = $object['id'] ?? null;
        if (!is_string($paymentId) || $paymentId === '') {
            return new JsonResponse(['message' => 'Missing payment intent id.'], Response::HTTP_BAD_REQUEST);
        }

        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $status = $object['status'] ?? null;

        $found = ($this->handlePaymentEvent)(new HandlePaymentEventCommand(
            eventType: $eventType,
            paymentId: $paymentId,
            paymentStatus: is_string($status) ? $status : null,
            flow: isset($metadata['flow']) ? (string) $metadata['flow'] : null,
            reservationId: isset($metadata['reservation_id']) ? (int) $metadata['reservation_id'] : null,
            paymentMethodId: self::id($object['payment_method'] ?? null),
        ));

        if (!$found) {
            return new JsonResponse(['message' => 'Reservation not found for payment intent.'], Response::HTTP_OK);
        }

        return new JsonResponse(['received' => true], Response::HTTP_OK);
    }

    /**
     * charge.refunded carries a charge (refunded amount, refunds list), the
     * refund.* events a refund.
     *
     * @param array<mixed> $object
     */
    private function refundEvent(string $eventType, array $object): JsonResponse
    {
        $paymentId = self::id($object['payment_intent'] ?? null);
        if ($paymentId === null) {
            return new JsonResponse(['message' => 'Missing payment intent id.'], Response::HTTP_BAD_REQUEST);
        }

        if ($eventType === 'charge.refunded') {
            $refunds = $object['refunds']['data'] ?? [];
            $lastRefund = is_array($refunds) && $refunds !== [] && is_array($refunds[0] ?? null) ? $refunds[0] : [];
            $amount = $object['amount_refunded'] ?? null;
            $command = new HandleRefundEventCommand(
                paymentId: $paymentId,
                refundStatus: is_string($lastRefund['status'] ?? null) ? $lastRefund['status'] : 'succeeded',
                refundId: self::id($lastRefund['id'] ?? null),
                amountCents: is_int($amount) ? $amount : null,
            );
        } else {
            $status = $object['status'] ?? null;
            $amount = $object['amount'] ?? null;
            $command = new HandleRefundEventCommand(
                paymentId: $paymentId,
                refundStatus: is_string($status) ? $status : null,
                refundId: self::id($object['id'] ?? null),
                amountCents: is_int($amount) ? $amount : null,
            );
        }

        if (!($this->handleRefundEvent)($command)) {
            return new JsonResponse(['message' => 'Reservation not found for payment intent.'], Response::HTTP_OK);
        }

        return new JsonResponse(['received' => true], Response::HTTP_OK);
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
