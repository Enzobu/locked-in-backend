<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:customers:purge-deactivated (#66).
 */
final class PurgeDeactivatedCustomersCommandTest extends AbstractApiTestCase
{
    private function runPurge(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:customers:purge-deactivated'));
        $tester->execute($input);

        return $tester;
    }

    public function testAnonymizesAccountsDeactivatedForLongerThanTheRetentionPeriod(): void
    {
        $gateway = new InMemoryPaymentGateway();
        static::getContainer()->set(PaymentGatewayInterface::class, $gateway);

        $old = $this->createCustomer('old@test.com');
        $old->setStripeCustomerId('cus_old')->setIsDeleted(true)->setDeletedAt(new \DateTimeImmutable('-13 months'));
        $recent = $this->createCustomer('recent@test.com');
        $recent->setIsDeleted(true)->setDeletedAt(new \DateTimeImmutable('-2 months'));
        $active = $this->createCustomer('active@test.com');
        $this->em->flush();

        $tester = $this->runPurge([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Anonymized 1 customer account(s)', $tester->getDisplay());
        self::assertSame(['cus_old'], $gateway->callsTo('deleteCustomer'));

        $this->em->clear();
        self::assertTrue($this->em->find(Customer::class, $old->getId())->isAnonymized());
        self::assertFalse($this->em->find(Customer::class, $recent->getId())->isAnonymized());
        self::assertFalse($this->em->find(Customer::class, $active->getId())->isAnonymized());
    }

    public function testDryRunChangesNothing(): void
    {
        $old = $this->createCustomer('old@test.com');
        $old->setIsDeleted(true)->setDeletedAt(new \DateTimeImmutable('-2 months'));
        $this->em->flush();

        $tester = $this->runPurge(['--months' => '1', '--dry-run' => true]);

        self::assertStringContainsString('Would anonymize 1 customer account(s)', $tester->getDisplay());
        $this->em->clear();
        self::assertFalse($this->em->find(Customer::class, $old->getId())->isAnonymized());
    }

    public function testRejectsAnInvalidRetentionPeriod(): void
    {
        self::assertSame(Command::INVALID, $this->runPurge(['--months' => '0'])->getStatusCode());
    }
}
