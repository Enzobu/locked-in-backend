<?php

namespace App\Tests\Functional\Admin;

use App\Audit\Domain\Entity\AuditLogEntry;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audit log of the admin API (#89): who changed what, and when.
 */
final class AdminAuditLogApiTest extends AbstractAdminApiTestCase
{
    public function testEverySuccessfulAdminWriteIsRecorded(): void
    {
        $this->wireLocker($this->lockerA, 'board-a');

        $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => 990]);
        $this->as($this->operatorA, 'POST', '/api/admin/lockers/'.$this->lockerA->getId().'/open', ['reason' => 'Customer stuck']);
        $device = $this->as($this->admin, 'POST', '/api/admin/locker-devices', ['identifier' => 'board-new', 'lockerBayId' => $this->lockerA->getLockerBay()->getId()])->toArray();

        $list = $this->as($this->admin, 'GET', '/api/admin/audit-log');
        self::assertSame(Response::HTTP_OK, $list->getStatusCode());
        $entries = $list->toArray()['member'];
        self::assertCount(3, $entries);

        // Most recent first; the secret of the new board is not in the request, only in the response, never stored.
        [$register, $open, $price] = $entries;
        self::assertSame(
            ['actorId' => $this->admin->getId(), 'actorEmail' => 'admin@test.com', 'companyId' => null, 'method' => 'POST', 'path' => '/api/admin/locker-devices', 'resource' => 'AdminLockerDevice', 'resourceId' => (string) $device['id'], 'statusCode' => 201],
            array_intersect_key($register, array_flip(['actorId', 'actorEmail', 'companyId', 'method', 'path', 'resource', 'resourceId', 'statusCode'])),
        );
        self::assertStringNotContainsString($device['secret'], json_encode($entries));

        self::assertSame('api_admin_lockers_open', $open['operation']);
        self::assertSame(['reason' => 'Customer stuck'], $open['payload']);
        self::assertSame((string) $this->lockerA->getId(), $open['resourceId']);
        self::assertSame($this->companyA->getId(), $open['companyId']);

        self::assertSame(['priceCents' => 990], $price['payload']);
        self::assertSame('PUT', $price['method']);
        self::assertNotNull($price['occurredAt']);

        $detail = $this->as($this->admin, 'GET', '/api/admin/audit-log/'.$open['id']);
        self::assertSame(Response::HTTP_OK, $detail->getStatusCode());
        self::assertSame($open['id'], $detail->toArray()['id']);
    }

    public function testReadsFailuresAndAnonymousRequestsAreNotRecorded(): void
    {
        $this->as($this->operatorA, 'GET', '/api/admin/lockers');
        $this->as($this->operatorA, 'POST', '/api/admin/lockers', ['number' => 1]);
        $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => -1]);
        $this->as(null, 'POST', '/api/admin/password/forgot', ['email' => 'operator-a@test.com']);

        self::assertSame(0, $this->em->getRepository(AuditLogEntry::class)->count([]));
    }

    public function testSecretsAreMasked(): void
    {
        $this->as($this->admin, 'POST', '/api/admin/users', [
            'email' => 'new-operator@test.com',
            'password' => 'Sup3r-secret-password!',
            'firstname' => 'New',
            'lastname' => 'Operator',
            'companyId' => $this->companyA->getId(),
        ]);

        $entries = $this->em->getRepository(AuditLogEntry::class)->findAll();
        self::assertCount(1, $entries, 'the user creation is recorded');
        self::assertSame('***', $entries[0]->getPayload()['password']);
        self::assertSame('new-operator@test.com', $entries[0]->getPayload()['email']);
    }

    public function testOperatorsReadTheActionsOfTheirCompany(): void
    {
        $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => 100]);
        $this->as($this->operatorB, 'PUT', '/api/admin/lockers/'.$this->lockerB->getId().'/price', ['priceCents' => 200]);
        $this->as($this->admin, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => 300]);

        $ofA = $this->as($this->operatorA, 'GET', '/api/admin/audit-log')->toArray()['member'];
        self::assertSame(['operator-a@test.com'], array_column($ofA, 'actorEmail'));
        $entryOfB = $this->as($this->admin, 'GET', '/api/admin/audit-log?actorId='.$this->operatorB->getId())->toArray()['member'];
        self::assertCount(1, $entryOfB);
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/audit-log/'.$entryOfB[0]['id'])->getStatusCode());

        self::assertCount(3, $this->as($this->admin, 'GET', '/api/admin/audit-log')->toArray()['member']);
        self::assertCount(2, $this->as($this->admin, 'GET', '/api/admin/audit-log?resource=AdminLocker&resourceId='.$this->lockerA->getId())->toArray()['member']);
        self::assertCount(1, $this->as($this->admin, 'GET', '/api/admin/audit-log?companyId='.$this->companyB->getId())->toArray()['member']);
        self::assertCount(0, $this->as($this->admin, 'GET', '/api/admin/audit-log?since='.urlencode((new \DateTimeImmutable('+1 hour'))->format(\DATE_ATOM)))->toArray()['member']);
        self::assertCount(3, $this->as($this->admin, 'GET', '/api/admin/audit-log?until='.urlencode((new \DateTimeImmutable('+1 hour'))->format(\DATE_ATOM)))->toArray()['member']);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/audit-log')->getStatusCode());
        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->as($this->admin, 'DELETE', '/api/admin/audit-log/'.$entryOfB[0]['id'])->getStatusCode());
    }
}
