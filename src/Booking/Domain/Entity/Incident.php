<?php

namespace App\Booking\Domain\Entity;

use App\Booking\Domain\Enum\IncidentResolution;
use App\Booking\Domain\Enum\IncidentStatus;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Domain\Exception\IncidentAlreadyResolved;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * A problem reported by the customer on one of their reservations (#99),
 * typically a locker that does not open. It keeps the locker concerned (the
 * reservation may be moved to another one) and a snapshot of what the
 * platform knew when it was reported (locker status, board presence, last
 * opening attempts, door events), then how the support or the customer
 * resolved it.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_incident_status_created_at', columns: ['status', 'created_at'])]
class Incident
{
    public const DESCRIPTION_MAX_LENGTH = 2000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Reservation $reservation;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Locker $locker;

    #[ORM\Column(length: 50, enumType: IncidentType::class)]
    private IncidentType $type;

    #[ORM\Column(length: 20, enumType: IncidentStatus::class)]
    private IncidentStatus $status = IncidentStatus::OPEN;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $diagnostics;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $acknowledgedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $acknowledgedAt = null;

    #[ORM\Column(length: 20, nullable: true, enumType: IncidentResolution::class)]
    private ?IncidentResolution $resolution = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $resolutionNote = null;

    // Null for a resolution chosen by the customer (self-service fallback).
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $resolvedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(Reservation $reservation, IncidentType $type, ?string $description, array $diagnostics, \DateTimeImmutable $now)
    {
        $this->reservation = $reservation;
        $this->locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        $this->type = $type;
        $description = $description !== null ? trim($description) : null;
        $this->description = $description !== '' ? $description : null;
        $this->diagnostics = $diagnostics;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservation(): Reservation
    {
        return $this->reservation;
    }

    public function getLocker(): Locker
    {
        return $this->locker;
    }

    public function getType(): IncidentType
    {
        return $this->type;
    }

    public function getStatus(): IncidentStatus
    {
        return $this->status;
    }

    public function isResolved(): bool
    {
        return $this->status === IncidentStatus::RESOLVED;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDiagnostics(): array
    {
        return $this->diagnostics;
    }

    public function getAcknowledgedBy(): ?User
    {
        return $this->acknowledgedBy;
    }

    public function getAcknowledgedAt(): ?\DateTimeImmutable
    {
        return $this->acknowledgedAt;
    }

    public function getResolution(): ?IncidentResolution
    {
        return $this->resolution;
    }

    public function getResolutionNote(): ?string
    {
        return $this->resolutionNote;
    }

    public function getResolvedBy(): ?User
    {
        return $this->resolvedBy;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * The support takes the incident in charge. Returns false (no change)
     * when it already was.
     *
     * @throws IncidentAlreadyResolved
     */
    public function acknowledge(User $user, \DateTimeImmutable $now): bool
    {
        $this->assertUnresolved();
        if ($this->status === IncidentStatus::ACKNOWLEDGED) {
            return false;
        }

        $this->status = IncidentStatus::ACKNOWLEDGED;
        $this->acknowledgedBy = $user;
        $this->acknowledgedAt = $now;
        $this->updatedAt = $now;

        return true;
    }

    /**
     * Closes the incident. $user is null when the customer resolved it with
     * a self-service fallback.
     *
     * @throws IncidentAlreadyResolved
     */
    public function resolve(IncidentResolution $resolution, ?string $note, ?User $user, \DateTimeImmutable $now): void
    {
        $this->assertUnresolved();

        $note = $note !== null ? trim($note) : null;
        $this->status = IncidentStatus::RESOLVED;
        $this->resolution = $resolution;
        $this->resolutionNote = $note !== '' ? $note : null;
        $this->resolvedBy = $user;
        $this->resolvedAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * @throws IncidentAlreadyResolved
     */
    public function assertUnresolved(): void
    {
        if ($this->isResolved()) {
            throw new IncidentAlreadyResolved();
        }
    }
}
