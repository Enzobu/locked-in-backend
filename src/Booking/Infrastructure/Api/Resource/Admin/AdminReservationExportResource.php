<?php

namespace App\Booking\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Infrastructure\Api\Provider\Admin\AdminReservationExportProvider;

/**
 * One row of the CSV export of the reservations in scope (#88): same
 * filters as the search, flat columns, amounts in cents.
 */
#[ApiResource(
    shortName: 'AdminReservationExport',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/reservations/export',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminReservationExportProvider::class,
            paginationEnabled: false,
            outputFormats: ['csv' => ['text/csv']],
            openapi: new OpenApiOperation(
                summary: 'Export the reservations in scope (CSV)',
                description: 'Same filters and order as GET /api/admin/reservations, without pagination, at most 10000 rows (narrow the filters beyond). One line per reservation, amounts in cents, dates in ISO 8601 (UTC).',
                parameters: [
                    new Parameter(name: 'q', in: 'query', description: 'Public code (RES-42) or id, or text in the email, first or last name of the customer.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'status', in: 'query', description: 'One status, or several separated by commas.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'companyId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'lockerBayId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'lockerId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'customerId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'from', in: 'query', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: 'to', in: 'query', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: 'period', in: 'query', required: false, schema: ['type' => 'string', 'enum' => ['current', 'upcoming', 'past']]),
                    new Parameter(name: 'overtimeOutstanding', in: 'query', required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: 'disputed', in: 'query', required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: 'openIncident', in: 'query', required: false, schema: ['type' => 'boolean']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminReservationExportResource
{
    public const MAX_ROWS = 10000;

    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id,
        public readonly ?string $publicCode,
        public readonly string $status,
        public readonly ?string $startsAt,
        public readonly ?string $endsAt,
        public readonly ?string $actualEndsAt,
        public readonly ?int $companyId,
        public readonly ?string $companyName,
        public readonly ?int $lockerBayId,
        public readonly ?string $lockerBayName,
        public readonly ?int $lockerId,
        public readonly ?int $lockerNumber,
        public readonly ?int $customerId,
        public readonly ?string $customerEmail,
        public readonly ?string $customerName,
        public readonly string $currency,
        public readonly int $plannedAmountCents,
        public readonly string $paymentStatus,
        public readonly int $overtimeMinutes,
        public readonly int $overtimeAmountCents,
        public readonly string $overtimePaymentStatus,
        public readonly bool $overtimeOutstanding,
        public readonly string $refundStatus,
        public readonly int $refundAmountCents,
        public readonly string $disputeStatus,
        public readonly ?string $cancelledAt,
        public readonly ?string $createdAt,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        $customer = $reservation->getCustomer();
        $locker = $reservation->getLocker();
        $bay = $locker?->getLockerBay();
        $company = $bay?->getCompany();
        $date = static fn (?\DateTimeImmutable $d): ?string => $d?->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);

        return new self(
            id: $reservation->getId(),
            publicCode: $reservation->getPublicCode(),
            status: $reservation->getStatus()->value,
            startsAt: $date($reservation->getStartsAt()),
            endsAt: $date($reservation->getEndsAt()),
            actualEndsAt: $date($reservation->getActualEndsAt()),
            companyId: $company?->getId(),
            companyName: $company?->getName(),
            lockerBayId: $bay?->getId(),
            lockerBayName: $bay?->getName(),
            lockerId: $locker?->getId(),
            lockerNumber: $locker?->getNumber(),
            customerId: $customer?->getId(),
            customerEmail: $customer?->getEmail(),
            customerName: $customer !== null ? trim($customer->getFirstname().' '.$customer->getLastname()) : null,
            currency: $reservation->getCurrency(),
            plannedAmountCents: $reservation->getPlannedAmountCents(),
            paymentStatus: $reservation->getPaymentStatus()->value,
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus()->value,
            overtimeOutstanding: $reservation->hasOutstandingOvertime(),
            refundStatus: $reservation->getRefundStatus()->value,
            refundAmountCents: $reservation->getRefundAmountCents(),
            disputeStatus: $reservation->getDisputeStatus()->value,
            cancelledAt: $date($reservation->getCancelledAt()),
            createdAt: $date($reservation->getCreatedAt()),
        );
    }
}
