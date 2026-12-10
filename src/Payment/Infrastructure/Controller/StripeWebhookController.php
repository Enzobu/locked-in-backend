<?php

namespace App\Payment\Infrastructure\Controller;

use App\Payment\Application\HandlePaymentEvent\HandlePaymentEvent;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEventCommand;
use App\Payment\Infrastructure\Stripe\StripeClient;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe webhook: the only hand-written API controller left (#101). It checks
 * the signature, reads the event and delegates to HandlePaymentEvent.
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
        ));

        if (!$found) {
            return new JsonResponse(['message' => 'Reservation not found for payment intent.'], Response::HTTP_OK);
        }

        return new JsonResponse(['received' => true], Response::HTTP_OK);
    }
}
