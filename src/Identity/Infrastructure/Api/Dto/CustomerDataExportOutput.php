<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\ExportCustomerData\CustomerDataExport;

/**
 * Response of GET /api/customers/me/export (right to data portability).
 */
final class CustomerDataExportOutput
{
    /**
     * @param list<ExportedReservationOutput>  $reservations
     * @param list<ExportedLockerActionOutput> $lockerActions
     * @param list<ExportedLegalAcceptanceOutput> $legalAcceptances
     */
    public function __construct(
        public readonly \DateTimeImmutable $exportedAt,
        public readonly ExportedCustomerOutput $customer,
        public readonly array $reservations,
        public readonly array $lockerActions,
        public readonly array $legalAcceptances,
    ) {
    }

    public static function fromExport(CustomerDataExport $export): self
    {
        return new self(
            exportedAt: $export->exportedAt,
            customer: ExportedCustomerOutput::fromEntity($export->customer),
            reservations: array_map(ExportedReservationOutput::fromEntity(...), $export->reservations),
            lockerActions: array_map(ExportedLockerActionOutput::fromEntity(...), $export->lockerActions),
            legalAcceptances: array_map(ExportedLegalAcceptanceOutput::fromEntity(...), $export->legalAcceptances),
        );
    }
}
