<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class DeviceLockerRepository implements DeviceLockerRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%env(string:LOCKER_WS_DEFAULT_DEVICE_ID)%')]
        private readonly string $defaultDeviceId,
    ) {
    }

    /**
     * Same device resolution as WebSocketLockerGateway: a locker without device
     * is driven by the default device, until #70 removes that fallback.
     */
    public function markLockersSeen(string $deviceId, \DateTimeImmutable $seenAt): int
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->update(Locker::class, 'l')
            ->set('l.lastSeenAt', ':seenAt')
            ->setParameter('seenAt', $seenAt);

        if ($deviceId === $this->defaultDeviceId) {
            $qb->where("l.deviceId = :deviceId OR l.deviceId IS NULL OR l.deviceId = ''");
        } else {
            $qb->where('l.deviceId = :deviceId');
        }

        return (int) $qb->setParameter('deviceId', $deviceId)->getQuery()->execute();
    }
}
