<?php

namespace App\Booking\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCancelReservationInput;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCloseReservationInput;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCompanySummary;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCustomerReference;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminLockerReference;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminRefundReservationInput;
use App\Booking\Infrastructure\Api\Processor\Admin\AdminCancelReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\Admin\AdminCloseReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\Admin\AdminRefundReservationProcessor;
use App\Booking\Infrastructure\Api\Processor\Admin\AdminRemindOvertimeProcessor;
use App\Booking\Infrastructure\Api\Provider\Admin\AdminReservationProvider;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Reservation as read and handled by the back office, inside the user's
 * scope (#108, #88): search, detail, cancellation, refund, manual close and
 * follow-up of an unpaid overtime. Every action is recorded in the audit
 * trail (GET /api/admin/reservations/{id}/timeline).
 */
#[ApiResource(
    shortName: 'AdminReservation',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/reservations',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminReservationProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Search the reservations in scope',
                parameters: [
                    new Parameter(name: 'q', in: 'query', description: 'Public code (RES-42) or id, or text in the email, first or last name of the customer.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'status', in: 'query', description: 'One status, or several separated by commas (pending,confirmed,active,completed,cancelled,expired).', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'companyId', in: 'query', description: 'Only the reservations of the lockers of this company.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'lockerBayId', in: 'query', description: 'Only the reservations of the lockers of this bay.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'lockerId', in: 'query', description: 'Only the reservations of this locker.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'customerId', in: 'query', description: 'Only the reservations of this customer.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'from', in: 'query', description: 'Reservations ending at or after this date (ISO 8601 with an offset, "+" encoded as %2B; 400 without one).', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: 'to', in: 'query', description: 'Reservations starting at or before this date (ISO 8601 with an offset).', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: 'period', in: 'query', description: 'current: the window covers now; upcoming: starts later, soonest first; past: ended, latest first. Absent: latest start first.', required: false, schema: ['type' => 'string', 'enum' => ['current', 'upcoming', 'past']]),
                    new Parameter(name: 'overtimeOutstanding', in: 'query', description: 'true: only the reservations with an unpaid overtime.', required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: 'disputed', in: 'query', description: 'true: only the reservations with a dispute (chargeback).', required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: 'openIncident', in: 'query', description: 'true: only the reservations with an incident not resolved yet.', required: false, schema: ['type' => 'boolean']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/reservations/{id}',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminReservationProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a reservation in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/reservations/{id}/cancel',
            requirements: ['id' => '\d+'],
            name: 'api_admin_reservations_cancel',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: AdminCancelReservationInput::class,
            read: false,
            processor: AdminCancelReservationProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Cancel a reservation',
                description: 'Cancels a PENDING or CONFIRMED reservation (409 otherwise: an ACTIVE reservation is closed) and frees its locker. refund: policy (default: full refund before startsAt, none after), full, none, or partial with refundAmountCents. A refund the provider rejects does not stop the cancellation: refundStatus is then "failed" and the refund can be asked again with /refund. The customer receives the cancellation email and push notification. reason is required and kept in the audit trail.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/reservations/{id}/refund',
            requirements: ['id' => '\d+'],
            name: 'api_admin_reservations_refund',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: AdminRefundReservationInput::class,
            read: false,
            processor: AdminRefundReservationProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Refund a reservation, in full or in part',
                description: 'Refunds the initial payment, whatever the status of the reservation, which is not changed: amountCents (absent: everything left, refundableAmountCents). Several partial refunds may follow each other. 409 when nothing is left to refund, 422 when the amount is above what is left, 502 when the provider refuses the refund, 503 when it cannot be reached (the attempt is recorded). The customer receives an email.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/reservations/{id}/close',
            requirements: ['id' => '\d+'],
            name: 'api_admin_reservations_close',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: AdminCloseReservationInput::class,
            read: false,
            processor: AdminCloseReservationProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Close a reservation',
                description: 'Closes a CONFIRMED or ACTIVE reservation at the server time, like the customer close: the overtime is charged off session, unless waiveOvertime is true. 409 from any other status.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/reservations/{id}/overtime-reminder',
            requirements: ['id' => '\d+'],
            name: 'api_admin_reservations_overtime_reminder',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: false,
            read: false,
            deserialize: false,
            processor: AdminRemindOvertimeProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Follow up an unpaid overtime',
                description: 'When the customer consented to the off-session charge and the last one was declined, the overtime is charged again now; otherwise (no consent, authentication required) the customer is sent the overtime email again, asking them to pay in the app. 409 when no overtime is due. No body.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminReservationResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        // Code shown to the customer (RES-42).
        public readonly ?string $publicCode = null,
        public readonly ?\DateTimeImmutable $startsAt = null,
        public readonly ?\DateTimeImmutable $endsAt = null,
        public readonly ?ReservationStatus $status = null,
        public readonly ?AdminCustomerReference $customer = null,
        public readonly ?AdminLockerReference $locker = null,
        public readonly ?AdminCompanySummary $company = null,
        public readonly ?int $plannedAmountCents = null,
        public readonly ?string $currency = null,
        public readonly ?PaymentStatus $paymentStatus = null,
        // Provider references, to find the payment in the Stripe dashboard.
        public readonly ?string $paymentId = null,
        public readonly ?\DateTimeImmutable $actualEndsAt = null,
        public readonly ?int $overtimeMinutes = null,
        public readonly ?int $overtimeAmountCents = null,
        public readonly ?PaymentStatus $overtimePaymentStatus = null,
        public readonly ?string $overtimePaymentId = null,
        public readonly ?int $overtimeChargeAttempts = null,
        public readonly bool $overtimeOutstanding = false,
        public readonly ?\DateTimeImmutable $cancelledAt = null,
        public readonly ?RefundStatus $refundStatus = null,
        // Total refunded or being refunded, and what can still be refunded (#88).
        public readonly ?int $refundAmountCents = null,
        public readonly ?int $refundableAmountCents = null,
        public readonly ?string $refundId = null,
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
        $company = $locker?->getLockerBay()?->getCompany();

        return new self(
            id: $reservation->getId(),
            publicCode: $reservation->getPublicCode(),
            startsAt: $reservation->getStartsAt(),
            endsAt: $reservation->getEndsAt(),
            status: $reservation->getStatus(),
            customer: $customer !== null ? AdminCustomerReference::fromEntity($customer) : null,
            locker: $locker !== null ? AdminLockerReference::fromEntity($locker) : null,
            company: $company !== null ? AdminCompanySummary::fromEntity($company) : null,
            plannedAmountCents: $reservation->getPlannedAmountCents(),
            currency: $reservation->getCurrency(),
            paymentStatus: $reservation->getPaymentStatus(),
            paymentId: $reservation->getPaymentIntentId(),
            actualEndsAt: $reservation->getActualEndsAt(),
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus(),
            overtimePaymentId: $reservation->getOvertimePaymentIntentId(),
            overtimeChargeAttempts: $reservation->getOvertimeChargeAttempts(),
            overtimeOutstanding: $reservation->hasOutstandingOvertime(),
            cancelledAt: $reservation->getCancelledAt(),
            refundStatus: $reservation->getRefundStatus(),
            refundAmountCents: $reservation->getRefundAmountCents(),
            refundableAmountCents: $reservation->getRefundableAmountCents(),
            refundId: $reservation->getRefundId(),
            disputeStatus: $reservation->getDisputeStatus(),
            disputeId: $reservation->getDisputeId(),
            offSessionConsentAt: $reservation->getOffSessionConsentAt(),
            createdAt: $reservation->getCreatedAt(),
            updatedAt: $reservation->getUpdatedAt(),
        );
    }
}
