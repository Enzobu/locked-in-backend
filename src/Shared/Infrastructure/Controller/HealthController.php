<?php

namespace App\Shared\Infrastructure\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Health check of the API (#80), for the container health check, the reverse
 * proxy and uptime monitoring: 200 when PHP runs and the database answers,
 * 503 otherwise. Public and outside the API firewalls; it reveals nothing but
 * the status.
 */
final class HealthController
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        try {
            $this->connection->executeQuery('SELECT 1')->fetchOne();
            $response = new JsonResponse(['status' => 'ok']);
        } catch (\Throwable) {
            $response = new JsonResponse(['status' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
