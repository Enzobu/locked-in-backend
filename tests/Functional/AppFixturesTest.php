<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Service\ReservationPricingService;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\Specification;
use App\DataFixtures\AppFixtures;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppFixturesTest extends AbstractApiTestCase
{
    public function testLightFixturesLoadCoherentDataset(): void
    {
        $_SERVER['FIXTURES_MODE'] = 'light';
        $_ENV['FIXTURES_MODE'] = 'light';
        putenv('FIXTURES_MODE=light');

        $fixtures = new AppFixtures(static::getContainer()->get(UserPasswordHasherInterface::class), new ReservationPricingService(), static::getContainer()->getParameter('app.legal_documents'));
        $fixtures->load($this->em);
        $this->em->clear();

        self::assertSame(5, $this->countRows(Specification::class));
        self::assertSame(2, $this->countRows(Company::class));
        self::assertSame(3, $this->countRows(User::class));
        self::assertSame(2, $this->countRows(Customer::class));
        self::assertGreaterThanOrEqual(4, $this->countRows(LockerBay::class));
        self::assertGreaterThanOrEqual(4, $this->countRows(Locker::class));
    }

    /**
     * @param class-string $className
     */
    private function countRows(string $className): int
    {
        return (int) $this->em->getRepository($className)->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
