<?php

namespace App\Booking\Domain\Entity;

use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Doctrine\ORM\Mapping as ORM;

/**
 * A booking of a locker for a time window.
 *
 * The status only changes through the transition methods (cancel, expire,
 * confirmPayment…), which enforce the allowed transitions. The API exposes
 * ReservationResource, never this entity.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Reservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $endsAt = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Customer $customer = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Locker $locker = null;

    #[ORM\Column(length: 50, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::PENDING;

    #[ORM\Column]
    private int $plannedAmountCents = 0;

    #[ORM\Column(length: 3)]
    private string $currency = 'eur';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $paymentIntentId = null;

    #[ORM\Column(length: 50, enumType: PaymentStatus::class)]
    private PaymentStatus $paymentStatus = PaymentStatus::UNPAID;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $actualEndsAt = null;

    #[ORM\Column]
    private int $overtimeMinutes = 0;

    #[ORM\Column]
    private int $overtimeAmountCents = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $overtimePaymentIntentId = null;

    #[ORM\Column(length: 50, enumType: PaymentStatus::class)]
    private PaymentStatus $overtimePaymentStatus = PaymentStatus::NONE;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $refundId = null;

    #[ORM\Column(length: 50, enumType: RefundStatus::class, options: ['default' => 'none'])]
    private RefundStatus $refundStatus = RefundStatus::NONE;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * Statuses a reservation can be cancelled from.
     */
    public const CANCELLABLE_STATUSES = [
        ReservationStatus::PENDING,
        ReservationStatus::CONFIRMED,
    ];

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt;

        return $this;
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setEndsAt(\DateTimeImmutable $endsAt): static
    {
        $this->endsAt = $endsAt;

        return $this;
    }

    /**
     * Code shown to the customer to identify the reservation ("RES-42"),
     * null until the reservation is persisted.
     */
    public function getPublicCode(): ?string
    {
        return $this->id !== null ? 'RES-'.$this->id : null;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): static
    {
        $this->customer = $customer;

        return $this;
    }

    public function getLocker(): ?Locker
    {
        return $this->locker;
    }

    public function setLocker(?Locker $locker): static
    {
        $this->locker = $locker;

        return $this;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPlannedAmountCents(): int
    {
        return $this->plannedAmountCents;
    }

    public function setPlannedAmountCents(int $plannedAmountCents): static
    {
        $this->plannedAmountCents = $plannedAmountCents;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = strtolower(trim($currency));

        return $this;
    }

    public function getPaymentIntentId(): ?string
    {
        return $this->paymentIntentId;
    }

    public function getPaymentStatus(): PaymentStatus
    {
        return $this->paymentStatus;
    }

    public function getActualEndsAt(): ?\DateTimeImmutable
    {
        return $this->actualEndsAt;
    }

    public function getOvertimeMinutes(): int
    {
        return $this->overtimeMinutes;
    }

    public function getOvertimeAmountCents(): int
    {
        return $this->overtimeAmountCents;
    }

    public function getOvertimePaymentIntentId(): ?string
    {
        return $this->overtimePaymentIntentId;
    }

    public function getOvertimePaymentStatus(): PaymentStatus
    {
        return $this->overtimePaymentStatus;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getRefundId(): ?string
    {
        return $this->refundId;
    }

    public function getRefundStatus(): RefundStatus
    {
        return $this->refundStatus;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isOwnedBy(Customer $customer): bool
    {
        if ($this->customer === null) {
            return false;
        }

        return $this->customer === $customer
            || ($customer->getId() !== null && $this->customer->getId() === $customer->getId());
    }

    /**
     * True while the reservation still commits the customer: it holds a slot
     * (pending payment, confirmed or in use) or its overtime charge is being
     * requested or processed. Such a reservation must be cancelled or closed,
     * or the charge settled, before the customer account can be deleted.
     */
    public function isUnsettled(): bool
    {
        return in_array($this->status, ReservationStatus::slotHolding(), true)
            || in_array($this->overtimePaymentStatus, [PaymentStatus::PENDING, PaymentStatus::PROCESSING], true);
    }

    /**
     * True when the initial payment went through.
     */
    public function isPaid(): bool
    {
        return $this->paymentStatus === PaymentStatus::SUCCEEDED && $this->paymentIntentId !== null;
    }

    // --- Transitions -------------------------------------------------------

    /**
     * Customer cancellation. Only an unstarted reservation (PENDING or
     * CONFIRMED) can be cancelled; the refund is recorded by recordRefund().
     *
     * @throws InvalidReservationTransition
     */
    public function cancel(\DateTimeImmutable $now): void
    {
        if (!in_array($this->status, self::CANCELLABLE_STATUSES, true)) {
            throw InvalidReservationTransition::cannot('cancelled', $this->status);
        }

        $this->status = ReservationStatus::CANCELLED;
        $this->cancelledAt = $now;
    }

    /**
     * Expires an unpaid PENDING reservation. Returns false (no change) otherwise.
     */
    public function expire(): bool
    {
        if ($this->status !== ReservationStatus::PENDING) {
            return false;
        }

        $this->status = ReservationStatus::EXPIRED;

        return true;
    }

    /**
     * The initial payment succeeded. A PENDING reservation becomes CONFIRMED.
     * A cancelled or expired reservation is never resurrected, and a reservation
     * already in use or completed keeps its status (late or replayed event).
     *
     * Returns false when nothing changed.
     */
    public function confirmPayment(): bool
    {
        if (in_array($this->status, [ReservationStatus::CANCELLED, ReservationStatus::EXPIRED], true)) {
            return false;
        }

        $this->paymentStatus = PaymentStatus::SUCCEEDED;
        if ($this->status === ReservationStatus::PENDING) {
            $this->status = ReservationStatus::CONFIRMED;
        }

        return true;
    }

    /**
     * The initial payment failed or was cancelled by the provider: an
     * unstarted reservation is cancelled.
     */
    public function failPayment(PaymentStatus $paymentStatus, \DateTimeImmutable $now): void
    {
        $this->paymentStatus = $paymentStatus;

        if (in_array($this->status, self::CANCELLABLE_STATUSES, true)) {
            $this->status = ReservationStatus::CANCELLED;
            $this->cancelledAt = $now;
        }
    }

    /**
     * The customer starts using a confirmed reservation.
     *
     * @throws InvalidReservationTransition
     */
    public function start(): void
    {
        if ($this->status !== ReservationStatus::CONFIRMED) {
            throw InvalidReservationTransition::cannot('started', $this->status);
        }

        $this->status = ReservationStatus::ACTIVE;
    }

    /**
     * Closes a paid reservation and records the overtime to charge, if any.
     *
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED or ACTIVE
     */
    public function complete(\DateTimeImmutable $actualEndsAt, int $overtimeMinutes, int $overtimeAmountCents): void
    {
        if (!in_array($this->status, ReservationStatus::paidAndOpen(), true)) {
            throw InvalidReservationTransition::cannot('closed', $this->status);
        }

        $this->status = ReservationStatus::COMPLETED;
        $this->actualEndsAt = $actualEndsAt;
        $this->overtimeMinutes = max(0, $overtimeMinutes);
        $this->overtimeAmountCents = max(0, $overtimeAmountCents);
        $this->overtimePaymentStatus = $this->overtimeAmountCents > 0 ? PaymentStatus::PENDING : PaymentStatus::NONE;
    }

    // --- Payment records ---------------------------------------------------

    /**
     * Records the payment created for the initial amount.
     */
    public function recordPayment(?string $paymentIntentId, PaymentStatus $status): void
    {
        $this->paymentIntentId = $paymentIntentId;
        $this->paymentStatus = $status;
    }

    /**
     * Records the overtime charge (or its failure, with a null id).
     */
    public function recordOvertimePayment(?string $paymentIntentId, PaymentStatus $status): void
    {
        $this->overtimePaymentIntentId = $paymentIntentId;
        $this->overtimePaymentStatus = $status;
    }

    /**
     * Status update of the overtime charge reported by the provider.
     */
    public function updateOvertimePaymentStatus(PaymentStatus $status): void
    {
        $this->overtimePaymentStatus = $status;
    }

    public function recordRefund(RefundStatus $status, ?string $refundId = null): void
    {
        $this->refundStatus = $status;
        $this->refundId = $refundId;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt ??= $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
