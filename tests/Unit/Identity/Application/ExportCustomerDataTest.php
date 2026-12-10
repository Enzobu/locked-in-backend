<?php

namespace App\Tests\Unit\Identity\Application;

use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Entity\LockerAction;
use App\Identity\Application\ExportCustomerData\ExportCustomerData;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Enum\LegalDocument;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\Identity\InMemoryLegalAcceptanceRepository;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Device\Application\InMemoryLockerActionRepository;
use PHPUnit\Framework\TestCase;

final class ExportCustomerDataTest extends TestCase
{
    use BookingFixtures;

    public function testGathersOnlyTheCustomersOwnData(): void
    {
        $reservations = new InMemoryReservationRepository();
        $actions = new InMemoryLockerActionRepository();
        $me = $this->customer();
        $other = $this->customer();
        $locker = $this->locker();

        $mine = $reservations->add($this->reservation($me, $locker, '2026-12-01 10:00', '2026-12-01 12:00'));
        $reservations->add($this->reservation($other, $locker, '2026-12-02 10:00', '2026-12-02 12:00'));
        $myAction = (new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN)->setRequestedByCustomer($me);
        $actions->save($myAction);
        $actions->save((new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN)->setRequestedByCustomer($other));

        $legal = new InMemoryLegalAcceptanceRepository();
        $myAcceptance = new LegalAcceptance($me, LegalDocument::TERMS_OF_SALE, '2026-12-11', new \DateTimeImmutable());
        $legal->add($myAcceptance);
        $legal->add(new LegalAcceptance($other, LegalDocument::TERMS_OF_SALE, '2026-12-11', new \DateTimeImmutable()));

        $export = (new ExportCustomerData($reservations, $actions, $legal))($me);

        self::assertSame($me, $export->customer);
        self::assertSame([$mine], $export->reservations);
        self::assertSame([$myAction], $export->lockerActions);
        self::assertSame([$myAcceptance], $export->legalAcceptances);
    }
}
