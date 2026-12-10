<?php

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\Specification;
use PHPUnit\Framework\TestCase;

/**
 * #84: the catalog entities refuse the values the admin inputs refuse, so a
 * caller that skips the validation cannot store them either.
 */
final class CatalogInvariantsTest extends TestCase
{
    public function testALockerHasAPositiveNumberAndNoNegativePrice(): void
    {
        $locker = (new Locker())->setNumber(1)->setPriceCents(0);
        self::assertSame(1, $locker->getNumber());
        self::assertSame(0, $locker->getPriceCents());

        $this->assertRefused(static fn () => (new Locker())->setNumber(0));
        $this->assertRefused(static fn () => (new Locker())->setPriceCents(-1));
    }

    public function testASpecificationHasPlausibleDimensions(): void
    {
        $specification = (new Specification())->setWidth(1)->setHeight(Specification::MAX_DIMENSION)->setDepth(45);
        self::assertSame(Specification::MAX_DIMENSION, $specification->getHeight());

        $this->assertRefused(static fn () => (new Specification())->setWidth(0));
        $this->assertRefused(static fn () => (new Specification())->setHeight(Specification::MAX_DIMENSION + 1));
        $this->assertRefused(static fn () => (new Specification())->setDepth(-5));
    }

    public function testDurationBoundsAreNotNegative(): void
    {
        $bay = (new LockerBay())->setMinDuration(0)->setMaxDuration(null);
        self::assertSame(0, $bay->getMinDuration());
        self::assertNull($bay->getMaxDuration());

        $this->assertRefused(static fn () => (new LockerBay())->setMinDuration(-1));
        $this->assertRefused(static fn () => (new LockerBay())->setMaxDuration(-1));
    }

    private function assertRefused(callable $change): void
    {
        try {
            $change();
            self::fail('The value must be refused.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }
}
