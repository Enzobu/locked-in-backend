<?php

namespace App\Tests\Functional\Admin;

use App\Catalog\Domain\Entity\Specification;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locker specifications in the admin API (#89).
 */
final class AdminSpecificationApiTest extends AbstractAdminApiTestCase
{
    public function testOperatorsReadEverySpecification(): void
    {
        $list = $this->as($this->operatorA, 'GET', '/api/admin/specifications');
        self::assertSame(Response::HTTP_OK, $list->getStatusCode());
        // Shared by every company: the specification of company B's locker too.
        $ids = self::ids($list);
        self::assertContains($this->lockerA->getSpecification()->getId(), $ids);
        self::assertContains($this->lockerB->getSpecification()->getId(), $ids);

        $detail = $this->as($this->operatorA, 'GET', '/api/admin/specifications/'.$this->lockerA->getSpecification()->getId())->toArray();
        self::assertSame(
            ['id', 'name', 'width', 'height', 'depth', 'material', 'rechargeable', 'lockerCount'],
            array_values(array_diff(array_keys($detail), ['@context', '@id', '@type'])),
        );
        self::assertSame(1, $detail['lockerCount']);
        self::assertSame([35, 30, 45], [$detail['width'], $detail['height'], $detail['depth']]);

        self::assertSame([$this->lockerB->getSpecification()->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/specifications?q='.urlencode($this->lockerB->getSpecification()->getName()))));
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/specifications/999999')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/specifications')->getStatusCode());
    }

    public function testOnlyAdminsManageTheSpecifications(): void
    {
        $payload = ['name' => 'XL - Bike', 'width' => 80, 'height' => 180, 'depth' => 60, 'material' => 'Steel', 'rechargeable' => true];
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/specifications', $payload)->getStatusCode());

        $created = $this->as($this->admin, 'POST', '/api/admin/specifications', $payload);
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertSame($payload + ['lockerCount' => 0], array_intersect_key($created->toArray(), $payload + ['lockerCount' => 0]));
        $url = '/api/admin/specifications/'.$created->toArray()['id'];

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', '/api/admin/specifications', $payload)->getStatusCode());

        $invalid = $this->as($this->admin, 'POST', '/api/admin/specifications', ['name' => ' ', 'width' => 0, 'depth' => 1001]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $invalid->getStatusCode());
        $paths = array_unique(array_column($invalid->toArray(false)['violations'], 'propertyPath'));
        sort($paths);
        self::assertSame(['depth', 'height', 'material', 'name', 'width'], $paths);
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'POST', '/api/admin/specifications', $payload + ['lockerCount' => 3])->getStatusCode());

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', $url, ['height' => 170])->getStatusCode());
        $patched = $this->as($this->admin, 'PATCH', $url, ['height' => 170, 'rechargeable' => false]);
        self::assertSame(Response::HTTP_OK, $patched->getStatusCode());
        self::assertSame(['XL - Bike', 80, 170, false], [$patched->toArray()['name'], $patched->toArray()['width'], $patched->toArray()['height'], $patched->toArray()['rechargeable']]);
        self::assertSame(
            Response::HTTP_CONFLICT,
            $this->as($this->admin, 'PATCH', $url, ['name' => $this->lockerA->getSpecification()->getName()])->getStatusCode(),
        );

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'DELETE', $url)->getStatusCode());
        self::assertSame(Response::HTTP_NO_CONTENT, $this->as($this->admin, 'DELETE', $url)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'DELETE', $url)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'PATCH', $url, ['height' => 1])->getStatusCode());
    }

    public function testASpecificationInUseIsKept(): void
    {
        $id = $this->lockerA->getSpecification()->getId();

        $response = $this->as($this->admin, 'DELETE', '/api/admin/specifications/'.$id);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('is used by 1 locker(s)', $response->toArray(false)['detail']);
        $this->em->clear();
        self::assertNotNull($this->em->find(Specification::class, $id));
    }
}
