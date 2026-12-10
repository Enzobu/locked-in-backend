<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AnonymizeCustomer\AnonymizeCustomer;
use App\Identity\Application\PurgeDeactivatedCustomers\PurgeDeactivatedCustomers;
use App\Identity\Application\PurgeDeactivatedCustomers\PurgeDeactivatedCustomersCommand;
use App\Identity\Domain\Entity\Customer;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Double\Notification\InMemoryPushDeviceRepository;
use PHPUnit\Framework\TestCase;

final class PurgeDeactivatedCustomersTest extends TestCase
{
    use BookingFixtures;

    private InMemoryCustomerRepository $customers;
    private InMemoryReservationRepository $reservations;
    private PurgeDeactivatedCustomers $purge;
    private \DateTimeImmutable $threshold;

    protected function setUp(): void
    {
        $this->customers = new InMemoryCustomerRepository();
        $this->reservations = new InMemoryReservationRepository();
        $this->purge = new PurgeDeactivatedCustomers(
            $this->customers,
            new AnonymizeCustomer($this->customers, $this->reservations, new InMemoryPaymentGateway(), new InMemoryPushDeviceRepository()),
        );
        $this->threshold = new \DateTimeImmutable('2025-12-10');
    }

    private function stored(?string $deactivatedAt): Customer
    {
        $customer = $this->customer()->setBirthDate(new \DateTimeImmutable('1990-01-01'));
        if ($deactivatedAt !== null) {
            $customer->setIsDeleted(true)->setDeletedAt(new \DateTimeImmutable($deactivatedAt));
        }
        $this->customers->customers[] = $customer;

        return $customer;
    }

    public function testAnonymizesOnlyAccountsDeactivatedBeforeTheThreshold(): void
    {
        $old = $this->stored('2025-01-01');
        $recent = $this->stored('2026-11-01');
        $active = $this->stored(null);

        $result = ($this->purge)(new PurgeDeactivatedCustomersCommand($this->threshold));

        self::assertSame([$old->getId()], $result->anonymized);
        self::assertSame([], $result->skipped);
        self::assertTrue($old->isAnonymized());
        self::assertFalse($recent->isAnonymized());
        self::assertFalse($active->isAnonymized());
    }

    public function testSkipsAnAccountWithAnOpenReservation(): void
    {
        $blocked = $this->stored('2025-01-01');
        $this->reservations->add($this->reservation($blocked, $this->locker(), '2026-12-20 10:00', '2026-12-20 12:00'));
        $purgeable = $this->stored('2025-02-01');

        $result = ($this->purge)(new PurgeDeactivatedCustomersCommand($this->threshold));

        self::assertSame([$purgeable->getId()], $result->anonymized);
        self::assertArrayHasKey((int) $blocked->getId(), $result->skipped);
        self::assertFalse($blocked->isAnonymized());
    }

    public function testDryRunChangesNothing(): void
    {
        $old = $this->stored('2025-01-01');

        $result = ($this->purge)(new PurgeDeactivatedCustomersCommand($this->threshold, dryRun: true));

        self::assertSame([$old->getId()], $result->anonymized);
        self::assertFalse($old->isAnonymized());
        self::assertSame(0, $this->customers->saveCount);
    }
}
