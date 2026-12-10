<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Doctrine\Repository;

use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceIdentifierTaken;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: LockerDevice does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class LockerDeviceRepository implements LockerDeviceRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findById(int $id): ?LockerDevice
    {
        return $this->entityManager->find(LockerDevice::class, $id);
    }

    public function findOneByIdentifier(string $identifier): ?LockerDevice
    {
        return $this->entityManager->getRepository(LockerDevice::class)->findOneBy(['identifier' => $identifier]);
    }

    public function findSilentSince(\DateTimeImmutable $before): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(LockerDevice::class, 'd')
            ->where('d.secretHash IS NOT NULL')
            ->andWhere('d.lastSeenAt < :before OR (d.lastSeenAt IS NULL AND d.createdAt < :before)')
            ->setParameter('before', $before)
            ->orderBy('d.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(LockerDevice $device): void
    {
        $this->entityManager->persist($device);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DeviceIdentifierTaken::of($device->getIdentifier(), $e);
        }
    }

    public function remove(LockerDevice $device): void
    {
        $this->entityManager->remove($device);
        $this->entityManager->flush();
    }
}
