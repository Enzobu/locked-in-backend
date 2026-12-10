<?php

namespace App\Booking\Domain\Entity;

use App\Booking\Domain\Enum\AuditActorType;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * One entry of the audit trail of a reservation (#88): who did what, when,
 * why and with which effect (amounts, refund, lockers…). Append only.
 *
 * The actor is a back-office user (cancellation, refund, manual close,
 * incident handling) or the customer (cancellation, incident report and
 * fallback). Its email is copied, so the entry stays readable whatever
 * happens to the account later.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_reservation_audit_reservation', columns: ['reservation_id', 'occurred_at'])]
class ReservationAuditEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Reservation $reservation;

    #[ORM\Column(length: 50, enumType: ReservationAuditAction::class)]
    private ReservationAuditAction $action;

    #[ORM\Column(length: 20, enumType: AuditActorType::class)]
    private AuditActorType $actorType;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $actorUser = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Customer $actorCustomer = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $actorEmail = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    /** @var array<string, scalar|null> */
    #[ORM\Column(type: 'json')]
    private array $details = [];

    #[ORM\Column]
    private \DateTimeImmutable $occurredAt;

    /**
     * @param array<string, scalar|null> $details
     */
    private function __construct(Reservation $reservation, ReservationAuditAction $action, AuditActorType $actorType, ?string $reason, array $details, \DateTimeImmutable $occurredAt)
    {
        $this->reservation = $reservation;
        $this->action = $action;
        $this->actorType = $actorType;
        $this->reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        $this->details = $details;
        $this->occurredAt = $occurredAt;
    }

    /**
     * @param array<string, scalar|null> $details
     */
    public static function byBackOffice(Reservation $reservation, ReservationAuditAction $action, User $user, ?string $reason, array $details, \DateTimeImmutable $occurredAt): self
    {
        $entry = new self($reservation, $action, AuditActorType::BACK_OFFICE, $reason, $details, $occurredAt);
        $entry->actorUser = $user;
        $entry->actorEmail = $user->getEmail();

        return $entry;
    }

    /**
     * @param array<string, scalar|null> $details
     */
    public static function byCustomer(Reservation $reservation, ReservationAuditAction $action, Customer $customer, ?string $reason, array $details, \DateTimeImmutable $occurredAt): self
    {
        $entry = new self($reservation, $action, AuditActorType::CUSTOMER, $reason, $details, $occurredAt);
        $entry->actorCustomer = $customer;
        $entry->actorEmail = $customer->getEmail();

        return $entry;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservation(): Reservation
    {
        return $this->reservation;
    }

    public function getAction(): ReservationAuditAction
    {
        return $this->action;
    }

    public function getActorType(): AuditActorType
    {
        return $this->actorType;
    }

    public function getActorUser(): ?User
    {
        return $this->actorUser;
    }

    public function getActorCustomer(): ?Customer
    {
        return $this->actorCustomer;
    }

    public function getActorEmail(): ?string
    {
        return $this->actorEmail;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
