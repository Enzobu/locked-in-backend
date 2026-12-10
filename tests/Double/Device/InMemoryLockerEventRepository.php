<?php

declare(strict_types=1);

namespace App\Tests\Double\Device;

use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;

final class InMemoryLockerEventRepository implements LockerEventRepositoryInterface
{
    /** @var list<LockerEvent> */
    public array $saved = [];

    public function save(LockerEvent $event): void
    {
        $this->saved[] = $event;
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_map(static fn (LockerEvent $event): string => (string) $event->getType()?->value, $this->saved);
    }
}
