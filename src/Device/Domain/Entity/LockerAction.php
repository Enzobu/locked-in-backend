<?php

namespace App\Device\Domain\Entity;

use App\Device\Domain\Enum\LockerActionType;
use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Ignore;

#[ORM\Entity]
class LockerAction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Locker $locker;

    #[ORM\Column(length: 50, enumType: LockerActionType::class)]
    private LockerActionType $type;

    #[ORM\Column(length: 50, enumType: LockerActionStatus::class)]
    private LockerActionStatus $status = LockerActionStatus::PENDING;

    #[ORM\ManyToOne]
    private ?Reservation $reservation = null;

    // LockerAction is no longer an API resource (#106), but the Locker resource
    // (Catalog) still describes its actions in the OpenAPI schema: never expose
    // the requesting accounts (password hash included) through it.
    #[ORM\ManyToOne]
    #[Ignore]
    private ?User $requestedByUser = null;

    #[ORM\ManyToOne]
    #[Ignore]
    private ?Customer $requestedByCustomer = null;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $errorMessage = null;

    // Why a back-office user opened the locker remotely (#89); null for a customer.
    #[ORM\Column(length: 500, nullable: true)]
    private ?string $reason = null;

    public function __construct()
    {
        $this->requestedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLocker(): ?Locker
    {
        return $this->locker ?? null;
    }

    public function setLocker(Locker $locker): static
    {
        $this->locker = $locker;

        return $this;
    }

    public function getType(): ?LockerActionType
    {
        return $this->type ?? null;
    }

    public function setType(LockerActionType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getStatus(): LockerActionStatus
    {
        return $this->status;
    }

    public function setStatus(LockerActionStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function setReservation(?Reservation $reservation): static
    {
        $this->reservation = $reservation;

        return $this;
    }

    public function getRequestedByUser(): ?User
    {
        return $this->requestedByUser;
    }

    public function setRequestedByUser(?User $requestedByUser): static
    {
        $this->requestedByUser = $requestedByUser;

        return $this;
    }

    public function getRequestedByCustomer(): ?Customer
    {
        return $this->requestedByCustomer;
    }

    public function setRequestedByCustomer(?Customer $requestedByCustomer): static
    {
        $this->requestedByCustomer = $requestedByCustomer;

        return $this;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function setRequestedAt(\DateTimeImmutable $requestedAt): static
    {
        $this->requestedAt = $requestedAt;

        return $this;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function setProcessedAt(?\DateTimeImmutable $processedAt): static
    {
        $this->processedAt = $processedAt;

        return $this;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function setErrorMessage(?string $errorMessage): static
    {
        $this->errorMessage = $errorMessage;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }
}
