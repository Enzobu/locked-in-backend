<?php

declare(strict_types=1);

namespace App\Audit\Infrastructure\EventListener;

use ApiPlatform\Metadata\HttpOperation;
use App\Audit\Application\RecordAdminAction\RecordAdminAction;
use App\Audit\Application\RecordAdminAction\RecordAdminActionCommand;
use App\Identity\Domain\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Audit log of the admin API (#89): every successful write (POST, PUT, PATCH,
 * DELETE) of an authenticated back-office user under /api/admin is recorded,
 * whatever the module. Reads, failures (4xx and 5xx) and anonymous requests
 * (login, password reset) are not. Recording never breaks the response: an
 * error is logged.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -100)]
final class AdminAuditListener
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly Security $security,
        private readonly RecordAdminAction $recordAdminAction,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if (!$event->isMainRequest()
            || !\in_array($request->getMethod(), self::WRITE_METHODS, true)
            || !str_starts_with($request->getPathInfo(), '/api/admin/')
            || !$response->isSuccessful()
        ) {
            return;
        }

        $operation = $request->attributes->get('_api_operation');
        $user = $this->security->getUser();
        if (!$operation instanceof HttpOperation || !$user instanceof User) {
            return;
        }

        try {
            ($this->recordAdminAction)(new RecordAdminActionCommand(
                actor: $user,
                method: $request->getMethod(),
                path: $request->getPathInfo(),
                operation: (string) ($operation->getName() ?? $request->attributes->get('_route', '')),
                resource: (string) ($operation->getShortName() ?? ''),
                resourceId: self::resourceId($request, $response),
                statusCode: $response->getStatusCode(),
                payload: self::payload($request),
                ip: $request->getClientIp(),
                platformWide: $this->security->isGranted('ROLE_ADMIN'),
            ));
        } catch (\Throwable $e) {
            $this->logger->error('Could not record an admin action in the audit log.', [
                'exception' => $e,
                'method' => $request->getMethod(),
                'path' => $request->getPathInfo(),
            ]);
        }
    }

    /**
     * The id in the URI, or the id of the resource created (POST).
     */
    private static function resourceId(Request $request, Response $response): ?string
    {
        $id = $request->attributes->get('id');
        if (\is_scalar($id) && (string) $id !== '') {
            return (string) $id;
        }

        $body = json_decode((string) $response->getContent(), true);
        $id = \is_array($body) ? ($body['id'] ?? null) : null;

        return \is_int($id) || \is_string($id) ? (string) $id : null;
    }

    /**
     * @return array<mixed>|null
     */
    private static function payload(Request $request): ?array
    {
        $content = $request->getContent();
        if ($content === '') {
            return null;
        }

        $decoded = json_decode($content, true);

        return \is_array($decoded) ? $decoded : ['_unparsed' => true];
    }
}
