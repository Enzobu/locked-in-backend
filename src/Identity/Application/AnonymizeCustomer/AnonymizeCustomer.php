<?php

namespace App\Identity\Application\AnonymizeCustomer;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\AccountDeletionBlocked;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;

/**
 * Erases the personal data of a customer (GDPR right to erasure), shared by
 * the account deletion requested by the customer and the purge of accounts
 * deactivated by the back office.
 *
 * - Refused while a reservation is open (pending payment, confirmed, in use)
 *   or an overtime charge is being processed: the customer cancels or closes
 *   it first. A pending reservation expires on its own after 30 minutes.
 * - The customer is deleted at the payment provider first (saved payment
 *   methods included). If the provider fails, nothing changes locally and the
 *   deletion can be retried.
 * - The customer row is then anonymized, not deleted: past reservations and
 *   payments are accounting records and stay linked to it, without any
 *   personal data. Locker actions stay linked the same way.
 * - The push notification tokens of the customer's devices are deleted.
 */
final class AnonymizeCustomer
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PushDeviceRepositoryInterface $pushDevices,
    ) {
    }

    /**
     * @throws AccountDeletionBlocked when a reservation or a payment is still open
     * @throws PaymentGatewayFailure  when the payment provider cannot delete the customer
     */
    public function __invoke(Customer $customer, \DateTimeImmutable $now): Customer
    {
        if ($customer->isAnonymized()) {
            return $customer;
        }

        $unsettled = array_values(array_filter(
            $this->reservations->findByCustomer($customer),
            static fn (Reservation $reservation): bool => $reservation->isUnsettled(),
        ));
        if ($unsettled !== []) {
            throw new AccountDeletionBlocked(array_map(
                static fn (Reservation $reservation): int => (int) $reservation->getId(),
                $unsettled,
            ));
        }

        $providerCustomerId = $customer->getStripeCustomerId();
        if ($providerCustomerId !== null && $providerCustomerId !== '') {
            $this->paymentGateway->deleteCustomer($providerCustomerId);
        }

        $customer->anonymize($now);
        $this->customers->save($customer);
        // Push tokens identify the customer's devices (#93).
        $this->pushDevices->removeAllOf($customer);

        return $customer;
    }
}
