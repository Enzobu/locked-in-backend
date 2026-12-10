<?php

namespace App\Tests\Unit\Service\Locker;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Application\LockerCommandService;
use App\Device\Domain\Port\LockerCommandResult;
use App\Device\Domain\Port\LockerGatewayInterface;
use PHPUnit\Framework\TestCase;

final class LockerCommandServiceTest extends TestCase
{
    public function testOpenDelegatesToGateway(): void
    {
        $locker = new Locker();
        $result = new LockerCommandResult(200, ['status' => 'opened']);
        $gateway = $this->createMock(LockerGatewayInterface::class);
        $gateway->expects(self::once())->method('open')->with($locker)->willReturn($result);

        self::assertSame($result, (new LockerCommandService($gateway))->open($locker));
    }
}
