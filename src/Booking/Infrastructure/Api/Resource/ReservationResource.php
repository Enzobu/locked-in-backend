<?php

namespace App\Booking\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Infrastructure\Api\Dto\CloseReservationOutput;
use App\Booking\Infrastructure\Api\Dto\CreateReservationInput;
use App\Booking\Infrastructure\Api\Dto\UpdateReservationInput;
use App\Booking\Infrastructure\Api\Processor\CloseReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\CreateReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\UpdateReservationProcessor;
use App\Booking\Infrastructure\Api\Provider\ReservationCollectionProvider;
use App\Booking\Infrastructure\Api\Provider\ReservationProvider;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * A customer's reservation as exposed by the API. The Reservation entity is
 * never serialized nor deserialized directly: statuses and amounts are only
 * changed by the server (#59).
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
        ),
        new Post(
            security: "is_granted('ROLE_CUSTOMER')",
            input: CreateReservationInput::class,
            processor: CreateReservationProcessor::class,
            // Server-managed fields (status, amounts…) are refused, not ignored.
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Hold a locker slot',
                description: 'Creates a PENDING reservation for the authenticated customer after checking the slot is bookable.',
            ),
        ),
        new Patch(
            security: "is_granted('ROLE_CUSTOMER')",
            input: UpdateReservationInput::class,
            read: false,
            processor: UpdateReservationProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Cancel a reservation',
                description: 'Only {"status": "cancelled"} is accepted: cancels a PENDING or CONFIRMED reservation, refunds it according to the cancellation policy and frees the slot.',
            ),
        ),
        new Post(
            uriTemplate: '/reservations/{id}/close',
            name: 'api_reservations_close',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            output: CloseReservationOutput::class,
            read: false,
            // The body is optional ({"actualEndsAt": …}) and read by the processor.
            deserialize: false,
            processor: CloseReservationProcessor::class,
            outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
            normalizationContext: ['skip_null_values' => false],
            openapi: new OpenApiOperation(
                summary: 'Close a reservation',
                description: 'Completes a CONFIRMED or ACTIVE reservation and charges the overtime off session. Responds 402 when the overtime charge fails (the reservation is completed anyway).',
            ),
        ),
    ],
)]
final class ReservationResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?\DateTimeImmutable $startsAt = null,
        public readonly ?\DateTimeImmutable $endsAt = null,
        // IRI of the locker.
        #[ApiProperty(openapiContext: ['type' => 'string', 'format' => 'iri-reference', 'example' => '/api/lockers/1'])]
        public readonly ?string $locker = null,
        public readonly ?ReservationStatus $status = null,
        public readonly ?int $plannedAmountCents = null,
        public readonly ?string $currency = null,
        public readonly ?string $paymentIntentId = null,
        public readonly ?PaymentStatus $paymentStatus = null,
        public readonly ?\DateTimeImmutable $actualEndsAt = null,
        public readonly ?int $overtimeMinutes = null,
        public readonly ?int $overtimeAmountCents = null,
        public readonly ?string $overtimePaymentIntentId = null,
        public readonly ?PaymentStatus $overtimePaymentStatus = null,
        public readonly ?\DateTimeImmutable $cancelledAt = null,
        public readonly ?string $refundId = null,
        public readonly ?RefundStatus $refundStatus = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
        // Aliases of startsAt and of the duration in minutes, kept for the mobile app (#77).
        public readonly ?\DateTimeImmutable $date = null,
        public readonly ?int $duration = null,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        $lockerId = $reservation->getLocker()?->getId();

        return new self(
            id: $reservation->getId(),
            startsAt: $reservation->getStartsAt(),
            endsAt: $reservation->getEndsAt(),
            locker: $lockerId !== null ? '/api/lockers/'.$lockerId : null,
            status: $reservation->getStatus(),
            plannedAmountCents: $reservation->getPlannedAmountCents(),
            currency: $reservation->getCurrency(),
            paymentIntentId: $reservation->getPaymentIntentId(),
            paymentStatus: $reservation->getPaymentStatus(),
            actualEndsAt: $reservation->getActualEndsAt(),
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentIntentId: $reservation->getOvertimePaymentIntentId(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus(),
            cancelledAt: $reservation->getCancelledAt(),
            refundId: $reservation->getRefundId(),
            refundStatus: $reservation->getRefundStatus(),
            createdAt: $reservation->getCreatedAt(),
            updatedAt: $reservation->getUpdatedAt(),
            date: $reservation->getDate(),
            duration: $reservation->getDuration(),
        );
    }
}
