<?php

namespace App\Booking\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Infrastructure\Api\Dto\CloseReservationOutput;
use App\Booking\Infrastructure\Api\Dto\LockerOpeningOutput;
use App\Booking\Infrastructure\Api\Dto\ReservedLockerOutput;
use App\Booking\Infrastructure\Api\Dto\OvertimePaymentOutput;
use App\Booking\Infrastructure\Api\Processor\CancelReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\CloseReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\OpenReservationLockerProcessor;
use App\Booking\Infrastructure\Api\Processor\SettleOvertimeProcessor;
use App\Booking\Infrastructure\Api\Provider\ReservationCollectionProvider;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Service\VatBreakdown;
use App\Payment\Domain\Service\VatRate;

/**
 * A customer's reservation as exposed by the API. The Reservation entity is
 * never serialized nor deserialized directly: statuses and amounts are only
 * changed by the server (#59). A reservation is created by
 * POST /api/payments/intents only, then changed by the actions below
 * (cancel, open, close, overtime-payment): there is no generic write.
 *
 * The locker is embedded with its specification, bay, company and address, so
 * the mobile app reads a page of reservations in one request (#77). The
 * customer is never embedded: it is always the authenticated one. Stripe
 * identifiers (payment intents, refund) stay on the server.
 */
#[ApiResource(
    shortName: 'Reservation',
    operations: [
        new Get(
            security: "is_granted('ROLE_CUSTOMER')",
            provider: ReservationProvider::class,
        ),
        new GetCollection(
            security: "is_granted('ROLE_CUSTOMER')",
            provider: ReservationCollectionProvider::class,
            paginationItemsPerPage: self::ITEMS_PER_PAGE,
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: self::MAXIMUM_ITEMS_PER_PAGE,
            openapi: new OpenApiOperation(
                summary: 'List the authenticated customer\'s reservations',
                description: 'Most recent first (startsAt descending, then id descending). '
                    .self::ITEMS_PER_PAGE.' reservations per page by default, `itemsPerPage` capped at '
                    .self::MAXIMUM_ITEMS_PER_PAGE.'. The locker is embedded with its specification, bay, company and address.',
            ),
        ),
        new Post(
            uriTemplate: '/reservations/{id}/cancel',
            name: 'api_reservations_cancel',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            // No body.
            input: false,
            read: false,
            deserialize: false,
            processor: CancelReservationProcessor::class,
            normalizationContext: ['skip_null_values' => false],
            openapi: new OpenApiOperation(
                summary: 'Cancel a reservation',
                description: 'Cancels a PENDING or CONFIRMED reservation and frees its slot. Cancellation policy: a PENDING reservation has its payment cancelled (nothing was charged); a CONFIRMED reservation is fully refunded when cancelled before startsAt, not refunded from startsAt; an ACTIVE reservation (locker opened) cannot be cancelled, it must be closed. No request body.',
                responses: [
                    '200' => new OpenApiResponse(description: 'Cancelled. refundStatus and refundAmountCents describe the refund.'),
                    '401' => new OpenApiResponse(description: 'Not authenticated.'),
                    '404' => new OpenApiResponse(description: 'Unknown reservation, or reservation of another customer.'),
                    '409' => new OpenApiResponse(description: 'The reservation is not PENDING or CONFIRMED.'),
                ],
            ),
        ),
        new Post(
            uriTemplate: '/reservations/{id}/close',
            name: 'api_reservations_close',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            // No body: the reservation ends at the server time.
            input: false,
            output: CloseReservationOutput::class,
            read: false,
            deserialize: false,
            processor: CloseReservationProcessor::class,
            outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
            normalizationContext: ['skip_null_values' => false],
            openapi: new OpenApiOperation(
                summary: 'Close a reservation',
                description: 'Completes a CONFIRMED or ACTIVE reservation at the server time and frees the locker. The overtime of an ACTIVE reservation past endsAt (after 5 minutes of grace) is charged off session on the card of the initial payment. Closing an already COMPLETED reservation returns it unchanged (no new charge). No request body.',
                responses: [
                    '200' => new OpenApiResponse(description: 'Completed. When overtimeOutstanding is true, the overtime charge was declined or needs an authentication: pay it with POST /api/reservations/{id}/overtime-payment.'),
                    '401' => new OpenApiResponse(description: 'Not authenticated.'),
                    '403' => new OpenApiResponse(description: 'Reservation of another customer.'),
                    '404' => new OpenApiResponse(description: 'Unknown reservation.'),
                    '409' => new OpenApiResponse(description: 'The reservation is PENDING, CANCELLED or EXPIRED.'),
                ],
            ),
        ),
        new Post(
            uriTemplate: '/reservations/{id}/overtime-payment',
            name: 'api_reservations_overtime_payment',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            // No body.
            input: false,
            output: OvertimePaymentOutput::class,
            read: false,
            deserialize: false,
            processor: SettleOvertimeProcessor::class,
            outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
            openapi: new OpenApiOperation(
                summary: 'Pay the unpaid overtime of a reservation',
                description: 'For a completed reservation whose overtime charge was declined or needs an authentication (overtimeOutstanding). Returns the client secret of a payment the app confirms with the Stripe payment sheet; the payment still waiting for the customer is reused. No request body.',
                responses: [
                    '200' => new OpenApiResponse(description: 'Payment to confirm in the app.'),
                    '401' => new OpenApiResponse(description: 'Not authenticated.'),
                    '404' => new OpenApiResponse(description: 'Unknown reservation, or reservation of another customer.'),
                    '409' => new OpenApiResponse(description: 'No unpaid overtime on this reservation.'),
                    '503' => new OpenApiResponse(description: 'The payment provider is unavailable: retry later.'),
                ],
            ),
        ),
        new Post(
            uriTemplate: '/reservations/{id}/open',
            name: 'api_reservations_open',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            // No body.
            input: false,
            output: LockerOpeningOutput::class,
            read: false,
            deserialize: false,
            processor: OpenReservationLockerProcessor::class,
            outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
            openapi: new OpenApiOperation(
                summary: 'Open the locker of a reservation',
                description: 'Sends an open command to the locker of the authenticated customer\'s reservation and waits for the device (5 s). The reservation must be CONFIRMED or ACTIVE and paid. It opens from 15 minutes before startsAt; a CONFIRMED reservation until endsAt, an ACTIVE one (already opened once) until it is closed, overtime included. The first successful opening makes the reservation ACTIVE. Every attempt is recorded as a locker action. No request body.',
                responses: [
                    '200' => new OpenApiResponse(description: 'Door opened (status "opened") or already open ("already_open").'),
                    '401' => new OpenApiResponse(description: 'Not authenticated.'),
                    '403' => new OpenApiResponse(description: 'Reservation not paid, or not CONFIRMED or ACTIVE (pending, cancelled, expired, completed).'),
                    '404' => new OpenApiResponse(description: 'Unknown reservation, or reservation of another customer.'),
                    '409' => new OpenApiResponse(description: 'Outside the opening window (too early, or a CONFIRMED reservation that has ended), or the locker is still in use by a previous reservation.'),
                    '429' => new OpenApiResponse(description: 'Too many attempts (per customer, or per locker). See the Retry-After header.'),
                    '502' => new OpenApiResponse(description: 'The device reported a failure (door not opened).'),
                    '504' => new OpenApiResponse(description: 'The device did not answer in time.'),
                ],
            ),
        ),
    ],
)]
final class ReservationResource
{
    public const ITEMS_PER_PAGE = 30;
    public const MAXIMUM_ITEMS_PER_PAGE = 100;

    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        // Code shown to the customer ("RES-42").
        #[ApiProperty(example: 'RES-42')]
        public readonly ?string $publicForm = null,
        public readonly ?\DateTimeImmutable $startsAt = null,
        public readonly ?\DateTimeImmutable $endsAt = null,
        public readonly ?ReservedLockerOutput $locker = null,
        public readonly ?ReservationStatus $status = null,
        // Price paid, including tax, then its breakdown (#91).
        public readonly ?int $plannedAmountCents = null,
        public readonly ?int $plannedAmountExcludingTaxCents = null,
        public readonly ?int $plannedVatAmountCents = null,
        // VAT rate in basis points: 2000 = 20 %.
        public readonly ?int $vatRateBasisPoints = null,
        public readonly ?string $currency = null,
        public readonly ?PaymentStatus $paymentStatus = null,
        public readonly ?\DateTimeImmutable $actualEndsAt = null,
        public readonly ?int $overtimeMinutes = null,
        public readonly ?int $overtimeAmountCents = null,
        public readonly ?PaymentStatus $overtimePaymentStatus = null,
        public readonly ?\DateTimeImmutable $cancelledAt = null,
        public readonly ?RefundStatus $refundStatus = null,
        public readonly ?int $refundAmountCents = null,
        // True while the overtime is unpaid: no new reservation until it is paid (#75).
        public readonly ?bool $overtimeOutstanding = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        $locker = $reservation->getLocker();
        $amounts = VatBreakdown::fromIncludingTax($reservation->getPlannedAmountCents(), VatRate::LOCKER_RENTAL);

        return new self(
            id: $reservation->getId(),
            publicForm: $reservation->getPublicCode(),
            startsAt: $reservation->getStartsAt(),
            endsAt: $reservation->getEndsAt(),
            locker: $locker !== null ? ReservedLockerOutput::fromEntity($locker) : null,
            status: $reservation->getStatus(),
            plannedAmountCents: $reservation->getPlannedAmountCents(),
            plannedAmountExcludingTaxCents: $amounts->excludingTaxCents,
            plannedVatAmountCents: $amounts->vatCents,
            vatRateBasisPoints: $amounts->rateBasisPoints,
            currency: $reservation->getCurrency(),
            paymentStatus: $reservation->getPaymentStatus(),
            actualEndsAt: $reservation->getActualEndsAt(),
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus(),
            cancelledAt: $reservation->getCancelledAt(),
            refundStatus: $reservation->getRefundStatus(),
            refundAmountCents: $reservation->getRefundAmountCents(),
            overtimeOutstanding: $reservation->hasOutstandingOvertime(),
            createdAt: $reservation->getCreatedAt(),
            updatedAt: $reservation->getUpdatedAt(),
        );
    }
}
