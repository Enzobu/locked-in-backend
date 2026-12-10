<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Runs a database operation from the long-running server. After each call the
 * services are reset, as messenger:consume does between two messages: the
 * unit of work is emptied and, in debug mode, the collected queries and logs
 * are dropped, so the memory does not grow. A database error (lost
 * connection, closed entity manager) is logged and recovered from instead of
 * stopping the server.
 */
#[WithMonologChannel('locker_ws')]
class DatabaseGuard
{
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'services_resetter')]
        private readonly ResetInterface $servicesResetter,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T|null null when the operation failed
     */
    public function run(string $what, callable $operation): mixed
    {
        try {
            return $operation();
        } catch (\Throwable $e) {
            $this->logger->error(\sprintf('Could not %s.', $what), ['error' => $e->getMessage()]);
            $this->recover();

            return null;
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
