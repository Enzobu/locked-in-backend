<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\AcknowledgeIncident\AcknowledgeIncident;
use App\Booking\Application\ApplyIncidentFallback\ApplyIncidentFallback;
use App\Booking\Application\ApplyIncidentFallback\ApplyIncidentFallbackCommand;
use App\Booking\Application\CancelReservation\ReservationCanceller;
use App\Booking\Application\Incident\IncidentFallbackPolicy;
use App\Booking\Application\Incident\LockerReassigner;
use App\Booking\Application\Incident\ReservationExtender;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Application\RefundReservation\RefundReservation;
use App\Booking\Application\ReportIncident\ReportIncident;
use App\Booking\Application\ReportIncident\ReportIncidentCommand;
use App\Booking\Application\ReservationRefunder;
use App\Booking\Application\ResolveIncident\ResolveIncident;
use App\Booking\Application\ResolveIncident\ResolveIncidentCommand;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentResolution;
use App\Booking\Domain\Enum\IncidentStatus;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\FallbackNotAvailable;
use App\Booking\Domain\Exception\IncidentAlreadyResolved;
use App\Booking\Domain\Exception\IncidentNotFound;
use App\Booking\Domain\Exception\IncidentNotReportable;
use App\Booking\Domain\Exception\InvalidExtension;
use App\Booking\Domain\Exception\RefundFailed;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Repository\LockerDiagnostics;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\Booking\FixedLockerDiagnostics;
use App\Tests\Double\Booking\InMemoryIncidentRepository;
use App\Tests\Double\Booking\InMemoryReservationAuditTrail;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\ImmediateTransactionManager;
use App\Tests\Double\InMemoryLockerLookup;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Incidents (#99): report, self-service fallback, handling by the support.
 */
#[CoversClass(ReportIncident::class)]
#[CoversClass(ApplyIncidentFallback::class)]
#[CoversClass(IncidentFallbackPolicy::class)]
#[CoversClass(LockerReassigner::class)]
#[CoversClass(ReservationExtender::class)]
#[CoversClass(AcknowledgeIncident::class)]
#[CoversClass(ResolveIncident::class)]
#[CoversClass(Incident::class)]
#[CoversClass(LockerDiagnostics::class)]
final class IncidentTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryIncidentRepository $incidents;
    private InMemoryPaymentGateway $gateway;
    private InMemoryReservationAuditTrail $auditTrail;
    private InMemoryLockerLookup $lockers;
    private FixedLockerDiagnostics $diagnostics;
    private RecordingNotifications $notifications;
    private Customer $owner;
    private User $operator;
    private Locker $booked;
    private Locker $spare;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->incidents = new InMemoryIncidentRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->auditTrail = new InMemoryReservationAuditTrail();
        $this->lockers = new InMemoryLockerLookup();
        $this->diagnostics = new FixedLockerDiagnostics();
        $this->notifications = new RecordingNotifications();
        $this->owner = $this->customer();
        $this->operator = (new User())->setEmail('operator@test.com')->setFirstname('Op')->setLastname('Erator');

        $size = new Specification();
        $this->booked = $this->lockers->add(1, $this->locker()->setNumber(1)->setSpecification($size));
        $this->spare = $this->lockers->add(2, (new Locker())->setNumber(2)->setPriceCents(1200)->setSpecification($size)->setLockerBay($this->booked->getLockerBay())->setStatus(LockerStatus::AVAILABLE));
    }

    private function paid(string $startsAt = '-10 minutes', string $endsAt = '+2 hours'): Reservation
    {
        $reservation = $this->reservation($this->owner, $this->booked, $startsAt, $endsAt);
        $reservation->recordPayment('pi_1', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();

        return $this->reservations->add($reservation);
    }

    private function report(Reservation $reservation, IncidentType $type = IncidentType::LOCKER_WONT_OPEN, ?Customer $by = null): Incident
    {
        $useCase = new ReportIncident($this->reservations, $this->incidents, $this->diagnostics, $this->auditTrail, $this->notifications->notifier);

        return $useCase(new ReportIncidentCommand((int) $reservation->getId(), $by ?? $this->owner, $type, '  The door stays shut.  '))->incident;
    }

    private function canceller(): ReservationCanceller
    {
        return new ReservationCanceller(
            new PendingPaymentCanceller($this->gateway, new NullLogger()),
            new ReservationRefunder($this->gateway, new NullLogger()),
            new LockerStateService($this->reservations),
            $this->notifications->notifier,
            $this->auditTrail,
        );
    }

    private function reassigner(): LockerReassigner
    {
        return new LockerReassigner($this->lockers, $this->reservations, new ImmediateTransactionManager(), new LockerStateService($this->reservations), $this->auditTrail);
    }

    private function fallback(Incident $incident, string $action, ?Customer $by = null): Incident
    {
        $useCase = new ApplyIncidentFallback($this->incidents, new IncidentFallbackPolicy($this->diagnostics), $this->reassigner(), $this->canceller(), $this->auditTrail);

        return $useCase(new ApplyIncidentFallbackCommand((int) $incident->getId(), $by ?? $this->owner, $action));
    }

    private function resolve(Incident $incident, ResolveIncidentCommand $command): Incident
    {
        $useCase = new ResolveIncident(
            $this->incidents,
            new RefundReservation(new ReservationRefunder($this->gateway, new NullLogger()), $this->reservations, $this->auditTrail, $this->notifications->notifier),
            $this->canceller(),
            $this->reassigner(),
            new ReservationExtender($this->lockers, $this->reservations, new ImmediateTransactionManager(), new LockerStateService($this->reservations), $this->auditTrail),
            $this->auditTrail,
            $this->notifications->notifier,
        );

        return $useCase($incident, $command);
    }

    // --- Report -----------------------------------------------------------

    public function testTheCustomerReportsAnIncidentWithTheLockerDiagnostics(): void
    {
        $this->diagnostics->lastAttemptStatus = 'failed';

        $incident = $this->report($this->paid());

        self::assertSame(IncidentStatus::OPEN, $incident->getStatus());
        self::assertSame('The door stays shut.', $incident->getDescription());
        self::assertSame($this->booked, $incident->getLocker());
        self::assertTrue($incident->getDiagnostics()['failureConfirmed']);
        self::assertSame('failed', $incident->getDiagnostics()['lastOpeningAttempt']['status']);
        // The back office is alerted; the report is audited with the customer as actor.
        self::assertSame(['incident_reported'], $this->notifications->mailer->types());
        self::assertSame(['incident_reported'], $this->auditTrail->actions());
        self::assertSame($this->owner, $this->auditTrail->last()->getActorCustomer());
    }

    public function testReportingTheSameProblemTwiceReturnsTheFirstIncident(): void
    {
        $reservation = $this->paid();
        $first = $this->report($reservation);

        self::assertSame($first, $this->report($reservation));
        self::assertNotSame($first, $this->report($reservation, IncidentType::LOCKER_DAMAGED));
        self::assertCount(2, $this->incidents->incidents);
    }

    public function testAnotherCustomersReservationIsNotFound(): void
    {
        $this->expectException(ReservationNotFound::class);
        $this->report($this->paid(), by: $this->customer());
    }

    public function testAnUnpaidReservationCannotHaveAnIncident(): void
    {
        $this->expectException(IncidentNotReportable::class);
        $this->report($this->reservations->add($this->reservation($this->owner, $this->booked, '+1 hour', '+2 hours')));
    }

    public function testAReservationEndedLessThanADayAgoCanHaveAnIncident(): void
    {
        $recent = $this->paid('-5 hours', '-3 hours');
        $recent->complete(new \DateTimeImmutable('-3 hours'), 0, 0);
        self::assertTrue(ReportIncident::isReportable($recent, new \DateTimeImmutable()));

        $old = $this->paid('-3 days', '-2 days');
        $old->complete(new \DateTimeImmutable('-2 days'), 0, 0);
        self::assertFalse(ReportIncident::isReportable($old, new \DateTimeImmutable()));
    }

    // --- Self-service fallback ----------------------------------------------

    public function testTheFallbackNeedsAConfirmedFailure(): void
    {
        $incident = $this->report($this->paid());

        $this->expectException(FallbackNotAvailable::class);
        $this->expectExceptionMessage('not confirmed');
        $this->fallback($incident, ApplyIncidentFallbackCommand::REASSIGN);
    }

    public function testTheReservationMovesToAFreeLockerOfTheSameBayAndSize(): void
    {
        $this->diagnostics->lastAttemptStatus = 'failed';
        $reservation = $this->paid();
        $incident = $this->report($reservation);

        $this->fallback($incident, ApplyIncidentFallbackCommand::REASSIGN);

        self::assertSame($this->spare, $reservation->getLocker());
        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(IncidentResolution::REASSIGNED, $incident->getResolution());
        self::assertNull($incident->getResolvedBy());
        // The incident keeps the locker that failed.
        self::assertSame($this->booked, $incident->getLocker());
        self::assertSame(['incident_reported', 'locker_reassigned', 'incident_resolved'], $this->auditTrail->actions());
        self::assertSame(['fromLockerId' => 1, 'fromLockerNumber' => 1, 'toLockerId' => 2, 'toLockerNumber' => 2], $this->auditTrail->entries[1]->getDetails());
    }

    public function testAnOfflineLockerConfirmsTheFailure(): void
    {
        $reservation = $this->paid();
        $incident = $this->report($reservation);
        $this->booked->setStatus(LockerStatus::OFFLINE);

        $this->fallback($incident, ApplyIncidentFallbackCommand::REASSIGN);

        self::assertSame($this->spare, $reservation->getLocker());
    }

    public function testNoFallbackWhenNoOtherLockerIsFree(): void
    {
        $this->diagnostics->lastAttemptStatus = 'failed';
        $other = $this->reservation($this->customer(), $this->spare, '-1 hour', '+1 hour');
        $other->confirmPayment();
        $this->reservations->add($other);
        $incident = $this->report($this->paid());

        $this->expectException(FallbackNotAvailable::class);
        $this->expectExceptionMessage('No other locker');
        $this->fallback($incident, ApplyIncidentFallbackCommand::REASSIGN);
    }

    public function testTheRefundFallbackCancelsWithAFullRefundEvenAfterTheStart(): void
    {
        $this->diagnostics->lastAttemptStatus = 'failed';
        $reservation = $this->paid('-30 minutes', '+1 hour');
        $incident = $this->report($reservation);

        $this->fallback($incident, ApplyIncidentFallbackCommand::REFUND);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertSame(IncidentResolution::REFUNDED, $incident->getResolution());
    }

    public function testNoFallbackOnceTheLockerWasOpened(): void
    {
        $this->diagnostics->lastAttemptStatus = 'failed';
        $reservation = $this->paid();
        $reservation->start();
        $incident = $this->report($reservation);

        $this->expectException(FallbackNotAvailable::class);
        $this->fallback($incident, ApplyIncidentFallbackCommand::REFUND);
    }

    public function testAnotherCustomersIncidentIsNotFound(): void
    {
        $incident = $this->report($this->paid());

        $this->expectException(IncidentNotFound::class);
        $this->fallback($incident, ApplyIncidentFallbackCommand::REFUND, $this->customer());
    }

    // --- Support ------------------------------------------------------------

    public function testTheSupportAcknowledgesOnce(): void
    {
        $incident = $this->report($this->paid());
        $useCase = new AcknowledgeIncident($this->incidents, $this->auditTrail);

        $useCase($incident, $this->operator);
        $useCase($incident, $this->operator);

        self::assertSame(IncidentStatus::ACKNOWLEDGED, $incident->getStatus());
        self::assertSame($this->operator, $incident->getAcknowledgedBy());
        self::assertSame(['incident_reported', 'incident_acknowledged'], $this->auditTrail->actions());
    }

    public function testARefundResolutionCancelsAReservationNotStarted(): void
    {
        $reservation = $this->paid();
        $incident = $this->report($reservation);

        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::REFUNDED, 'Sorry', refundAmountCents: 1000));

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(1000, $reservation->getRefundAmountCents());
        self::assertSame(IncidentStatus::RESOLVED, $incident->getStatus());
        self::assertSame($this->operator, $incident->getResolvedBy());
        self::assertSame('Sorry', $incident->getResolutionNote());
        self::assertSame(['incident_reported', 'reservation_cancelled', 'incident_resolved'], $this->notifications->mailer->types());
        self::assertSame(['cancelled', 'incident_resolved'], $this->notifications->push->types());
    }

    public function testARefundResolutionOnAnActiveReservationOnlyRefunds(): void
    {
        $reservation = $this->paid();
        $reservation->start();
        $incident = $this->report($reservation, IncidentType::DOOR_WONT_CLOSE);

        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::REFUNDED));

        self::assertSame(ReservationStatus::ACTIVE, $reservation->getStatus());
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertSame(['incident_reported', 'refunded', 'incident_resolved'], $this->auditTrail->actions());
    }

    public function testAFailedRefundLeavesTheIncidentOpen(): void
    {
        $reservation = $this->paid();
        $reservation->start();
        $incident = $this->report($reservation);
        $this->gateway->failing = true;

        try {
            $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::REFUNDED));
            self::fail('The refund failed.');
        } catch (RefundFailed) {
            self::assertSame(IncidentStatus::OPEN, $incident->getStatus());
        }
    }

    public function testAnExtensionIsFreeAndPushesTheEnd(): void
    {
        $reservation = $this->paid();
        $end = $reservation->getEndsAt();
        $incident = $this->report($reservation);

        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::EXTENDED, extensionMinutes: 30));

        self::assertEquals($end?->modify('+30 minutes'), $reservation->getEndsAt());
        self::assertSame(2400, $reservation->getPlannedAmountCents());
        self::assertSame(['incident_reported', 'extended', 'incident_resolved'], $this->auditTrail->actions());
    }

    public function testNoExtensionOverAnotherReservation(): void
    {
        $reservation = $this->paid('-10 minutes', '+1 hour');
        $next = $this->reservation($this->customer(), $this->booked, '+90 minutes', '+3 hours');
        $next->confirmPayment();
        $this->reservations->add($next);
        $incident = $this->report($reservation);

        try {
            $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::EXTENDED, extensionMinutes: 60));
            self::fail('The next reservation starts before the extended end.');
        } catch (InvalidExtension) {
            self::assertSame(IncidentStatus::OPEN, $incident->getStatus());
        }
    }

    public function testTheSupportMovesTheReservationToTheChosenLocker(): void
    {
        $reservation = $this->paid();
        $incident = $this->report($reservation);

        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::REASSIGNED, locker: $this->spare));

        self::assertSame($this->spare, $reservation->getLocker());
    }

    public function testTheChosenLockerMustBeFree(): void
    {
        $other = $this->reservation($this->customer(), $this->spare, '-1 hour', '+1 hour');
        $other->confirmPayment();
        $this->reservations->add($other);
        $incident = $this->report($this->paid());

        $this->expectException(SlotAlreadyBooked::class);
        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::REASSIGNED, locker: $this->spare));
    }

    public function testAResolvedIncidentCannotBeResolvedAgain(): void
    {
        $incident = $this->report($this->paid());
        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::NO_ACTION, 'Works fine'));

        $this->expectException(IncidentAlreadyResolved::class);
        $this->resolve($incident, new ResolveIncidentCommand($this->operator, IncidentResolution::NO_ACTION, 'Again'));
    }
}
