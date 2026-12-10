<?php

namespace App\Identity\Application\ExportCustomerData;

use App\Booking\Domain\Entity\Reservation;
use App\Device\Domain\Entity\LockerAction;
use App\Identity\Domain\Entity\Customer;

/**
 * Everything the application stores about one customer.
 */
final readonly class CustomerDataExport
{
    /**
     * @param list<Reservation>  $reservations
     * @param list<LockerAction> $lockerActions
     */
    public function __construct(
        public \DateTimeImmutable $exportedAt,
        public Customer $customer,
        public array $reservations,
        public array $lockerActions,
    ) {
    }
}
