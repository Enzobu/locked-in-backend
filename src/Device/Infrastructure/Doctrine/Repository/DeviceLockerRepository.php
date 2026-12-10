<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\InvalidDoorWiring;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class DeviceLockerRepository implements DeviceLockerRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function markLockersSeen(LockerDevice $device, \DateTimeImmutable $seenAt): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->update(Locker::class, 'l')
            ->set('l.lastSeenAt', ':seenAt')
            ->where('l.device = :device')
            ->setParameter('seenAt', $seenAt)
            ->setParameter('device', $device)
            ->getQuery()
            ->execute();
    }

    public function findLockerOnChannel(LockerDevice $device, int $channel): ?Locker
    {
        return $this->entityManager->getRepository(Locker::class)->findOneBy(['device' => $device, 'channel' => $channel]);
    }

    public function saveWiring(Locker $locker): void
    {
        $this->entityManager->persist($locker);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            $device = $locker->getDevice();

            throw InvalidDoorWiring::channelTaken($device?->getIdentifier() ?? '?', (int) $locker->getChannel(), $e);
        }
    }
}
