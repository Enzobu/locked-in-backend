<?php

namespace App\Notification\Infrastructure\Doctrine\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: PushDevice does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class PushDeviceRepository implements PushDeviceRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findOneByToken(string $token): ?PushDevice
    {
        return $this->entityManager->getRepository(PushDevice::class)->findOneBy(['token' => $token]);
    }

    public function findByCustomerId(int $customerId): array
    {
        /** @var list<PushDevice> $devices */
        $devices = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(PushDevice::class, 'd')
            ->where('IDENTITY(d.customer) = :customer')
            ->setParameter('customer', $customerId)
            ->orderBy('d.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $devices;
    }

    public function hasDevices(Customer $customer): bool
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(d.id)')
            ->from(PushDevice::class, 'd')
            ->where('d.customer = :customer')
            ->setParameter('customer', $customer)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function save(PushDevice $device): void
    {
        $this->entityManager->persist($device);
        $this->entityManager->flush();
    }

    public function remove(PushDevice $device): void
    {
        $this->entityManager->remove($device);
        $this->entityManager->flush();
    }

    public function removeAllOf(Customer $customer): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(PushDevice::class, 'd')
            ->where('d.customer = :customer')
            ->setParameter('customer', $customer)
            ->getQuery()
            ->execute();
    }
}
