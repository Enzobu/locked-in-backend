<?php

namespace App\Booking\Domain\Repository;

use App\Catalog\Domain\Enum\LockerStatus;

/**
 * Snapshot of the state of a reservation's locker (#99), kept on the
 * incident so the support sees what the platform knew when it was reported.
 */
final readonly class LockerDiagnostics
{
    /**
     * @param array{status: string, requestedAt: string|null, error: string|null}|null $lastOpeningAttempt last attempt to open the locker for this reservation
     * @param list<array{type: string, occurredAt: string|null}>                         $recentEvents       events of the locker in the last 24 hours, latest first
     */
    public function __construct(
        public LockerStatus $lockerStatus,
        public ?string $deviceIdentifier,
        public ?\DateTimeImmutable $deviceLastSeenAt,
        public ?array $lastOpeningAttempt,
        public int $failedOpeningAttempts,
        public int $successfulOpenings,
        public array $recentEvents,
    ) {
    }

    /**
     * True when the platform itself confirms that the locker cannot be
     * opened: it is offline or out of order (board silent, #72), not wired to
     * a door, or the last opening attempt of the reservation failed.
     */
    public function failureConfirmed(): bool
    {
        return in_array($this->lockerStatus, [LockerStatus::OFFLINE, LockerStatus::OUT_OF_ORDER], true)
            || $this->deviceIdentifier === null
            || ($this->lastOpeningAttempt['status'] ?? null) === 'failed';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'lockerStatus' => $this->lockerStatus->value,
            'deviceIdentifier' => $this->deviceIdentifier,
            'deviceLastSeenAt' => $this->deviceLastSeenAt?->format(\DateTimeInterface::ATOM),
            'lastOpeningAttempt' => $this->lastOpeningAttempt,
            'failedOpeningAttempts' => $this->failedOpeningAttempts,
            'successfulOpenings' => $this->successfulOpenings,
            'recentEvents' => $this->recentEvents,
            'failureConfirmed' => $this->failureConfirmed(),
        ];
    }
}
