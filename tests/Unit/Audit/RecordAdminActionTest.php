<?php

declare(strict_types=1);

namespace App\Tests\Unit\Audit;

use App\Audit\Application\RecordAdminAction\RecordAdminAction;
use App\Audit\Application\RecordAdminAction\RecordAdminActionCommand;
use App\Audit\Domain\Entity\AuditLogEntry;
use App\Audit\Domain\Repository\AuditLogRepositoryInterface;
use App\Audit\Domain\Service\AuditPayload;
use App\Catalog\Domain\Entity\Company;
use App\Identity\Domain\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Audit log of the admin API (#89).
 */
final class RecordAdminActionTest extends TestCase
{
    public function testRecordsWhoDidWhatAndWhen(): void
    {
        $repository = new class () implements AuditLogRepositoryInterface {
            /** @var list<AuditLogEntry> */
            public array $entries = [];

            public function add(AuditLogEntry $entry): void
            {
                $this->entries[] = $entry;
            }
        };
        $company = new Company();
        (new \ReflectionProperty(Company::class, 'id'))->setValue($company, 5);
        $user = (new User())->setEmail('operator@test.com')->setCompany($company);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 12);

        $entry = (new RecordAdminAction($repository, new MockClock('2026-12-10 10:00:00')))(new RecordAdminActionCommand(
            actor: $user,
            method: 'POST',
            path: '/api/admin/lockers/3/open',
            operation: 'api_admin_lockers_open',
            resource: 'AdminLockerAction',
            resourceId: '3',
            statusCode: 201,
            payload: ['reason' => 'Customer stuck', 'password' => 'secret!'],
            ip: '10.0.0.1',
        ));

        self::assertSame([$entry], $repository->entries);
        self::assertSame('2026-12-10 10:00:00', $entry->getOccurredAt()->format('Y-m-d H:i:s'));
        self::assertSame([12, 'operator@test.com', 5], [$entry->getActorId(), $entry->getActorEmail(), $entry->getCompanyId()]);
        self::assertSame(['POST', '/api/admin/lockers/3/open', 'api_admin_lockers_open'], [$entry->getMethod(), $entry->getPath(), $entry->getOperation()]);
        self::assertSame(['AdminLockerAction', '3', 201, '10.0.0.1'], [$entry->getResource(), $entry->getResourceId(), $entry->getStatusCode(), $entry->getIp()]);
        self::assertSame(['reason' => 'Customer stuck', 'password' => AuditPayload::MASK], $entry->getPayload());

        $admin = (new RecordAdminAction($repository, new MockClock()))(new RecordAdminActionCommand($user, 'DELETE', '/api/admin/x/1', 'op', 'X', '1', 204, null, null, platformWide: true));
        self::assertNull($admin->getCompanyId(), 'a platform admin acts for no company');
        self::assertNull($admin->getPayload());
    }

    public function testMasksTheSecretsAtAnyDepth(): void
    {
        self::assertSame(
            ['email' => 'a@b.c', 'plainPassword' => '***', 'nested' => ['deviceSecret' => '***', 'refreshToken' => '***', 'list' => [['newPassword' => '***']]], 'count' => 3],
            AuditPayload::sanitize(['email' => 'a@b.c', 'plainPassword' => 'x', 'nested' => ['deviceSecret' => 'y', 'refreshToken' => 'z', 'list' => [['newPassword' => 'w']]], 'count' => 3]),
        );
    }

    public function testBoundsTheSize(): void
    {
        $sanitized = AuditPayload::sanitize(['note' => str_repeat('a', AuditPayload::MAX_BYTES), 'other' => 1]);

        self::assertSame(['_truncated' => true, '_keys' => ['note', 'other']], $sanitized);
    }
}
