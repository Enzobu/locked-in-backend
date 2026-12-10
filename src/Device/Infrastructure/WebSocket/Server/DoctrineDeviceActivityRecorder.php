<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Application\RecordDeviceSeen\RecordDeviceSeen;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeenCommand;
use App\Device\Application\RecordLockerEvent\RecordLockerEvent;
use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Runs the Device use cases from the long-running server. After each call the
 * services are reset, as messenger:consume does between two messages: the
 * unit of work is emptied and, in debug mode, the collected queries and logs
 * are dropped, so the memory does not grow. A database error (lost
 * connection, closed entity manager) is logged and recovered from instead of
 * stopping the server.
 */
#[WithMonologChannel('locker_ws')]
final class DoctrineDeviceActivityRecorder implements DeviceActivityRecorder
{
    public function __construct(
        private readonly RecordDeviceSeen $recordDeviceSeen,
        private readonly RecordLockerEvent $recordLockerEvent,
        private readonly ManagerRegistry $doctrine,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'services_resetter')]
        private readonly ResetInterface $servicesResetter,
    ) {
    }

    public function deviceSeen(string $deviceId, \DateTimeImmutable $seenAt): void
    {
        $this->guard('lastSeenAt', fn () => ($this->recordDeviceSeen)(new RecordDeviceSeenCommand($deviceId, $seenAt)));
    }

    public function lockerEvent(int $lockerId, string $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->guard(
            'locker event',
            fn () => ($this->recordLockerEvent)(new RecordLockerEventCommand($lockerId, $type, $payload, $occurredAt)),
        );
    }

    private function guard(string $what, callable $operation): void
    {
        try {
            $operation();
        } catch (\Throwable $e) {
            $this->logger->error(\sprintf('Could not record the %s.', $what), ['error' => $e->getMessage()]);
            $this->recover();
        } finally {
            $this->servicesResetter->reset();
        }
    }

    /**
     * Drops a dead connection (it reconnects lazily on the next query) and
     * replaces an entity manager closed by the error.
     */
    private function recover(): void
    {
        $manager = $this->doctrine->getManager();
        if ($manager instanceof EntityManagerInterface) {
            $manager->getConnection()->close();
            if (!$manager->isOpen()) {
                $this->doctrine->resetManager();
            }
        }
    }
}
