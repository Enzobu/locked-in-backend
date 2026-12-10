<?php

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * In-memory Catalog persistence for the use case tests: one store, one fake
 * repository per interface. save() only records the call.
 */
final class InMemoryCatalog
{
    /** @var array<string, object> */
    private array $byId = [];

    /** @var list<object> */
    public array $saved = [];

    /** @var list<object> */
    public array $removed = [];

    /** @var array<string, int> lockers using each specification, by name */
    public array $specificationUsage = [];

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    public function add(object $entity, int $id): object
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);
        $this->byId[$entity::class.'#'.$id] = $entity;

        return $entity;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    public function find(string $class, int $id): ?object
    {
        return $this->byId[$class.'#'.$id] ?? null;
    }

    public function companies(): CompanyRepositoryInterface
    {
        return new class ($this) implements CompanyRepositoryInterface {
            public function __construct(private readonly InMemoryCatalog $catalog)
            {
            }

            public function findById(int $id): ?Company
            {
                return $this->catalog->find(Company::class, $id);
            }

            public function save(Company $company): void
            {
                $this->catalog->saved[] = $company;
            }
        };
    }

    public function lockerBays(): LockerBayRepositoryInterface
    {
        return new class ($this) implements LockerBayRepositoryInterface {
            public function __construct(private readonly InMemoryCatalog $catalog)
            {
            }

            public function findById(int $id): ?LockerBay
            {
                return $this->catalog->find(LockerBay::class, $id);
            }

            public function save(LockerBay $lockerBay): void
            {
                $this->catalog->saved[] = $lockerBay;
            }
        };
    }

    public function lockers(): LockerRepositoryInterface
    {
        return new class ($this) implements LockerRepositoryInterface {
            public function __construct(private readonly InMemoryCatalog $catalog)
            {
            }

            public function findById(int $id): ?Locker
            {
                return $this->catalog->find(Locker::class, $id);
            }

            public function save(Locker $locker): void
            {
                $this->catalog->saved[] = $locker;
            }
        };
    }

    public function specifications(): SpecificationRepositoryInterface
    {
        return new class ($this) implements SpecificationRepositoryInterface {
            public function __construct(private readonly InMemoryCatalog $catalog)
            {
            }

            public function findById(int $id): ?Specification
            {
                return $this->catalog->find(Specification::class, $id);
            }

            public function save(Specification $specification): void
            {
                $this->catalog->saved[] = $specification;
            }

            public function remove(Specification $specification): void
            {
                $this->catalog->removed[] = $specification;
            }

            public function countLockers(Specification $specification): int
            {
                return $this->catalog->specificationUsage[(string) $specification->getName()] ?? 0;
            }
        };
    }
}
