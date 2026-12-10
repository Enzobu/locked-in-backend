<?php

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\CreateSpecification\CreateSpecification;
use App\Catalog\Application\CreateSpecification\CreateSpecificationCommand;
use App\Catalog\Application\DeleteSpecification\DeleteSpecification;
use App\Catalog\Application\UpdateSpecification\UpdateSpecification;
use App\Catalog\Application\UpdateSpecification\UpdateSpecificationCommand;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Exception\SpecificationInUse;
use PHPUnit\Framework\TestCase;

/**
 * Locker specifications managed by the admin API (#89).
 */
final class SpecificationUseCasesTest extends TestCase
{
    private InMemoryCatalog $catalog;

    protected function setUp(): void
    {
        $this->catalog = new InMemoryCatalog();
    }

    public function testCreatesASpecification(): void
    {
        $specification = (new CreateSpecification($this->catalog->specifications()))(
            new CreateSpecificationCommand('XS - Mini', 20, 15, 30, 'Steel', true),
        );

        self::assertSame('XS - Mini', $specification->getName());
        self::assertSame([20, 15, 30], [$specification->getWidth(), $specification->getHeight(), $specification->getDepth()]);
        self::assertSame('Steel', $specification->getMaterial());
        self::assertTrue($specification->isRechargeable());
        self::assertSame([$specification], $this->catalog->saved);
    }

    public function testUpdatesOnlyTheGivenFields(): void
    {
        $specification = $this->specification();

        (new UpdateSpecification($this->catalog->specifications()))($specification, new UpdateSpecificationCommand(height: 42, rechargeable: true));

        self::assertSame('S', $specification->getName());
        self::assertSame([25, 42, 35], [$specification->getWidth(), $specification->getHeight(), $specification->getDepth()]);
        self::assertSame('Steel', $specification->getMaterial());
        self::assertTrue($specification->isRechargeable());
        self::assertSame([$specification], $this->catalog->saved);

        (new UpdateSpecification($this->catalog->specifications()))($specification, new UpdateSpecificationCommand('S2', 1, 2, 3, 'Wood', false));
        self::assertSame(['S2', 1, 2, 3, 'Wood', false], [
            $specification->getName(), $specification->getWidth(), $specification->getHeight(),
            $specification->getDepth(), $specification->getMaterial(), $specification->isRechargeable(),
        ]);
    }

    public function testDeletesASpecificationNoLockerUses(): void
    {
        $specification = $this->specification();

        (new DeleteSpecification($this->catalog->specifications()))($specification);

        self::assertSame([$specification], $this->catalog->removed);
    }

    public function testKeepsASpecificationInUse(): void
    {
        $specification = $this->specification();
        $this->catalog->specificationUsage['S'] = 3;

        try {
            (new DeleteSpecification($this->catalog->specifications()))($specification);
            self::fail('A specification in use must not be deleted.');
        } catch (SpecificationInUse $e) {
            self::assertSame('Specification "S" is used by 3 locker(s): give them another specification first.', $e->getMessage());
        }
        self::assertSame([], $this->catalog->removed);
    }

    private function specification(): Specification
    {
        return $this->catalog->add(
            (new Specification())->setName('S')->setWidth(25)->setHeight(20)->setDepth(35)->setMaterial('Steel')->setIsRechargeable(false),
            7,
        );
    }
}
