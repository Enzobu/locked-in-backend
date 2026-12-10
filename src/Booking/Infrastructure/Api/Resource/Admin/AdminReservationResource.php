<?php

namespace App\Booking\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCustomerReference;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminLockerReference;
use App\Booking\Infrastructure\Api\Provider\Admin\AdminReservationProvider;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Reservation as read by the back office, inside the user's scope. Replaces the
 * current, upcoming and past reservations of the Twig locker page; the search,
 * detail and actions of #88 build on it.
 */
#[ApiResource(
    shortName: 'AdminReservation',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/reservations',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminReservationProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the reservations in scope',
                parameters: [
                    new Parameter(name: 'lockerId', in: 'query', description: 'Only the reservations of this locker.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'period', in: 'query', description: 'current: the window covers now; upcoming: starts later, soonest first; past: ended, latest first. Absent: every reservation, latest start first.', required: false, schema: ['type' => 'string', 'enum' => ['current', 'upcoming', 'past']]),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/reservations/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminReservationProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a reservation in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminReservationResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?\DateTimeImmutable $startsAt = null,
        public readonly ?\DateTimeImmutable $endsAt = null,
        public readonly ?ReservationStatus $status = null,
        public readonly ?AdminCustomerReference $customer = null,
        public readonly ?AdminLockerReference $locker = null,
        public readonly ?int $plannedAmountCents = null,
        public readonly ?string $currency = null,
        public readonly ?PaymentStatus $paymentStatus = null,
        public readonly ?\DateTimeImmutable $actualEndsAt = null,
        public readonly ?int $overtimeMinutes = null,
        public readonly ?int $overtimeAmountCents = null,
        public readonly ?PaymentStatus $overtimePaymentStatus = null,
        public readonly ?\DateTimeImmutable $cancelledAt = null,
        public readonly ?RefundStatus $refundStatus = null,
        // Dispute (chargeback) reported by the provider (#82): answered from the Stripe dashboard.
        public readonly ?DisputeStatus $disputeStatus = null,
        public readonly ?string $disputeId = null,
        // When the customer agreed to save the card and pay the overtime off session (#92); null: overtime paid in the app.
        public readonly ?\DateTimeImmutable $offSessionConsentAt = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        $customer = $reservation->getCustomer();
        $locker = $reservation->getLocker();

        return new self(
            id: $reservation->getId(),
            startsAt: $reservation->getStartsAt(),
            endsAt: $reservation->getEndsAt(),
            status: $reservation->getStatus(),
            customer: $customer !== null ? AdminCustomerReference::fromEntity($customer) : null,
            locker: $locker !== null ? AdminLockerReference::fromEntity($locker) : null,
            plannedAmountCents: $reservation->getPlannedAmountCents(),
            currency: $reservation->getCurrency(),
            paymentStatus: $reservation->getPaymentStatus(),
            actualEndsAt: $reservation->getActualEndsAt(),
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus(),
            cancelledAt: $reservation->getCancelledAt(),
            refundStatus: $reservation->getRefundStatus(),
            disputeStatus: $reservation->getDisputeStatus(),
            disputeId: $reservation->getDisputeId(),
            offSessionConsentAt: $reservation->getOffSessionConsentAt(),
            createdAt: $reservation->getCreatedAt(),
            updatedAt: $reservation->getUpdatedAt(),
        );
    }
}
