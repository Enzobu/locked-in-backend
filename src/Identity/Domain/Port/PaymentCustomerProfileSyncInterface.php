<?php

namespace App\Identity\Domain\Port;

use App\Identity\Domain\Entity\Customer;

/**
 * Copies the profile of a customer (email, name, phone) to its customer at the
 * payment provider, so receipts and the provider dashboard stay up to date
 * (#78). Implemented by the Payment module.
 *
 * Best effort: the profile is saved locally first and stays the reference. The
 * implementation never throws; a failure is logged and the next profile change
 * sends the whole profile again. Does nothing for a customer without a
 * provider customer yet (it is created with the current profile on first payment).
 */
interface PaymentCustomerProfileSyncInterface
{
    public function sync(Customer $customer): void;
}
