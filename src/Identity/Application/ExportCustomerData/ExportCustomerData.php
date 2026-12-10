<?php

namespace App\Identity\Application\ExportCustomerData;

use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Device\Domain\Repository\LockerActionRepositoryInterface;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Repository\LegalAcceptanceRepositoryInterface;

/**
 * Gathers the personal data of a customer for the right to data portability:
 * profile, addresses, reservations with their payments and consents, locker
 * actions, and the accepted versions of the legal documents (#92).
 * Only data linked to this customer is read.
 */
final class ExportCustomerData
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LockerActionRepositoryInterface $lockerActions,
        private readonly LegalAcceptanceRepositoryInterface $legalAcceptances,
    ) {
    }

    public function __invoke(Customer $customer): CustomerDataExport
    {
        return new CustomerDataExport(
            exportedAt: new \DateTimeImmutable(),
            customer: $customer,
            reservations: $this->reservations->findByCustomer($customer),
            lockerActions: $this->lockerActions->findRequestedByCustomer($customer),
            legalAcceptances: $this->legalAcceptances->findByCustomer($customer),
        );
    }
}
