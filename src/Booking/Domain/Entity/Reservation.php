<?php

namespace App\Booking\Domain\Entity;

use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Doctrine\ORM\Mapping as ORM;
use App\Shared\Domain\Time\Utc;

/**
 * A booking of a locker for a time window.
 *
 * The status only changes through the transition methods (cancel, expire,
 * confirmPayment…), which enforce the allowed transitions. The API exposes
 * ReservationResource, never this entity.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\HasLifecycleCallbacks]
// Overlap check on a locker (#73), then the scheduled jobs: expiry of PENDING
// reservations by age, automatic completion by end (#74).
#[ORM\Index(name: 'idx_reservation_locker_window', columns: ['locker_id', 'starts_at', 'ends_at'])]
#[ORM\Index(name: 'idx_reservation_status_ends_at', columns: ['status', 'ends_at'])]
#[ORM\Index(name: 'idx_reservation_status_created_at', columns: ['status', 'created_at'])]
// Lookup of the reservation of a payment by the webhook (#82).
#[ORM\Index(name: 'idx_reservation_payment_intent', columns: ['payment_intent_id'])]
#[ORM\Index(name: 'idx_reservation_overtime_payment_intent', columns: ['overtime_payment_intent_id'])]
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

    // Payment method of the initial payment, charged off session for the overtime (#75).
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $paymentMethodId = null;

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

    // Number of overtime charges requested, each with its own idempotency key (#75).
    #[ORM\Column(options: ['default' => 0])]
    private int $overtimeChargeAttempts = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $overtimeChargeAttemptedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $refundId = null;

    #[ORM\Column(length: 50, enumType: RefundStatus::class, options: ['default' => 'none'])]
    private RefundStatus $refundStatus = RefundStatus::NONE;

    // Total refunded or being refunded, in cents: one refund at cancellation,
    // or several partial ones from the back office (#88).
    #[ORM\Column(options: ['default' => 0])]
    private int $refundAmountCents = 0;

    // Number of refunds requested, each with its own idempotency key (#88).
    #[ORM\Column(options: ['default' => 0])]
    private int $refundRequests = 0;

    // Last end-of-reservation reminder sent (#93), so none is sent twice.
    #[ORM\Column(length: 20, enumType: ReservationReminder::class, options: ['default' => 'none'])]
    private ReservationReminder $lastReminder = ReservationReminder::NONE;

    // Customer's consent to save the card and charge the overtime off session (#92):
    // when it was given, and the version of the terms of sale it refers to.
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $offSessionConsentAt = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $offSessionConsentTermsVersion = null;

    // Dispute (chargeback) on a payment of the reservation, reported by the webhook (#82).
    #[ORM\Column(length: 50, enumType: DisputeStatus::class, options: ['default' => 'none'])]
    private DisputeStatus $disputeStatus = DisputeStatus::NONE;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $disputeId = null;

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

    /**
     * Overtime charge statuses that leave the overtime unpaid: the customer must
     * settle it before booking again (#75).
     */
    public const OUTSTANDING_OVERTIME_STATUSES = [
        PaymentStatus::FAILED,
        PaymentStatus::REQUIRES_ACTION,
        PaymentStatus::REQUIRES_PAYMENT_METHOD,
        PaymentStatus::REQUIRES_CONFIRMATION,
        PaymentStatus::CANCELED,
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
        // Kept in UTC (#85): the window is computed the same way whatever the offset given.
        $this->startsAt = Utc::of($startsAt);

        return $this;
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setEndsAt(\DateTimeImmutable $endsAt): static
    {
        $this->endsAt = Utc::of($endsAt);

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

    public function getPaymentMethodId(): ?string
    {
        return $this->paymentMethodId;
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

    public function getOvertimeChargeAttempts(): int
    {
        return $this->overtimeChargeAttempts;
    }

    public function getOvertimeChargeAttemptedAt(): ?\DateTimeImmutable
    {
        return $this->overtimeChargeAttemptedAt;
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

    public function getRefundAmountCents(): int
    {
        return $this->refundAmountCents;
    }

    public function getRefundRequests(): int
    {
        return $this->refundRequests;
    }

    /**
     * What can still be refunded on the initial payment, in cents: the amount
     * paid minus what was already refunded or is being refunded. The overtime
     * charge is never refunded here.
     */
    public function getRefundableAmountCents(): int
    {
        if (!$this->isPaid()) {
            return 0;
        }

        return max(0, $this->plannedAmountCents - $this->refundAmountCents);
    }

    public function getOffSessionConsentAt(): ?\DateTimeImmutable
    {
        return $this->offSessionConsentAt;
    }

    public function getOffSessionConsentTermsVersion(): ?string
    {
        return $this->offSessionConsentTermsVersion;
    }

    /**
     * True when the customer consented to the off-session charge of the
     * overtime on the card of the initial payment (#92).
     */
    public function hasOffSessionConsent(): bool
    {
        return $this->offSessionConsentAt !== null;
    }

    public function getDisputeStatus(): DisputeStatus
    {
        return $this->disputeStatus;
    }

    public function getDisputeId(): ?string
    {
        return $this->disputeId;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getLastReminder(): ReservationReminder
    {
        return $this->lastReminder;
    }

    /**
     * Records that a reminder is being sent. Returns false (no change) when
     * this reminder or a later one was already sent.
     */
    public function recordReminder(ReservationReminder $reminder): bool
    {
        if (!$reminder->isAfter($this->lastReminder)) {
            return false;
        }

        $this->lastReminder = $reminder;

        return true;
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
     * True when the reservation was closed with an overtime that is still
     * unpaid (charge declined, authentication required…). The customer cannot
     * book again until it is settled (#75).
     */
    public function hasOutstandingOvertime(): bool
    {
        return $this->status === ReservationStatus::COMPLETED
            && $this->overtimeAmountCents > 0
            && in_array($this->overtimePaymentStatus, self::OUTSTANDING_OVERTIME_STATUSES, true);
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
     * The initial payment can no longer be made (cancelled at the provider,
     * or never created): an unstarted reservation is cancelled.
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
        $this->actualEndsAt = Utc::of($actualEndsAt);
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

    public function recordPaymentMethod(?string $paymentMethodId): void
    {
        if ($paymentMethodId !== null && $paymentMethodId !== '') {
            $this->paymentMethodId = $paymentMethodId;
        }
    }

    /**
     * Starts a new overtime charge request and returns its idempotency key:
     * "overtime-{id}" for the first one, so a replayed close never charges
     * twice, then "overtime-{id}-{n}" so a retry after a declined charge is a
     * new request at the provider (which caches the result of a key).
     */
    public function startOvertimeChargeAttempt(\DateTimeImmutable $now): string
    {
        ++$this->overtimeChargeAttempts;
        $this->overtimeChargeAttemptedAt = $now;

        $key = 'overtime-'.(string) $this->id;

        return $this->overtimeChargeAttempts === 1 ? $key : $key.'-'.$this->overtimeChargeAttempts;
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

    /**
     * Starts a new refund request and returns its idempotency key:
     * "refund-{id}" for the first one (a replayed cancellation never refunds
     * twice), then "refund-{id}-{n}" for each further partial refund (#88).
     */
    public function startRefundRequest(): string
    {
        ++$this->refundRequests;

        $key = 'refund-'.(string) $this->id;

        return $this->refundRequests === 1 ? $key : $key.'-'.$this->refundRequests;
    }

    /**
     * Records a refund added to the previous ones (#88): a refund accepted by
     * the provider adds its amount to the refunded total, a failed one only
     * changes the status (the total stays what was really refunded).
     */
    public function recordAdditionalRefund(RefundStatus $status, ?string $refundId, int $amountCents): void
    {
        $this->refundStatus = $status;
        if (!in_array($status, [RefundStatus::PENDING, RefundStatus::REQUIRES_ACTION, RefundStatus::SUCCEEDED], true)) {
            return;
        }

        $this->refundId = $refundId ?? $this->refundId;
        // Never more than what was paid (a replayed request returns the same refund).
        $this->refundAmountCents = min(max($this->plannedAmountCents, 0), $this->refundAmountCents + max(0, $amountCents));
    }

    /**
     * Moves an unstarted reservation to another locker (#99: the booked
     * locker does not open). The window and the price stay the same.
     *
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED
     */
    public function reassignTo(Locker $locker): void
    {
        if ($this->status !== ReservationStatus::CONFIRMED) {
            throw InvalidReservationTransition::cannot('moved to another locker', $this->status);
        }

        $this->locker = $locker;
    }

    /**
     * Extends a paid reservation free of charge (#99, commercial gesture
     * after an incident). The planned amount does not change.
     *
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED or ACTIVE
     */
    public function extendUntil(\DateTimeImmutable $endsAt): void
    {
        if (!in_array($this->status, ReservationStatus::paidAndOpen(), true)) {
            throw InvalidReservationTransition::cannot('extended', $this->status);
        }
        if ($this->endsAt !== null && $endsAt <= $this->endsAt) {
            throw new \InvalidArgumentException('An extension ends after the current end.');
        }

        $this->endsAt = Utc::of($endsAt);
        // The end-of-reservation reminders are sent again for the new end.
        $this->lastReminder = ReservationReminder::NONE;
    }

    public function recordRefund(RefundStatus $status, ?string $refundId = null, int $amountCents = 0): void
    {
        $this->refundStatus = $status;
        $this->refundId = $refundId;
        $this->refundAmountCents = max(0, $amountCents);
    }

    /**
     * Refund update reported by the provider (webhook). A null refund id or
     * amount keeps the known value.
     */
    public function updateRefund(RefundStatus $status, ?string $refundId = null, ?int $amountCents = null): void
    {
        $this->refundStatus = $status;
        $this->refundId = $refundId ?? $this->refundId;
        if ($amountCents !== null) {
            $this->refundAmountCents = max(0, $amountCents);
        }
    }

    /**
     * Records the customer's consent to save the card of the initial payment
     * and charge the overtime on it off session (#92).
     */
    public function recordOffSessionConsent(\DateTimeImmutable $at, string $termsVersion): void
    {
        $this->offSessionConsentAt = $at;
        $this->offSessionConsentTermsVersion = $termsVersion;
    }

    /**
     * Dispute update reported by the provider. A null dispute id keeps the known one.
     */
    public function recordDispute(DisputeStatus $status, ?string $disputeId = null): void
    {
        $this->disputeStatus = $status;
        $this->disputeId = $disputeId ?? $this->disputeId;
    }

    /**
     * An attempt to pay the initial amount failed (card declined, failed
     * authentication). The payment can still be retried by the customer on
     * the same payment, so the reservation stays PENDING until it is paid,
     * cancelled or expired (#82). Ignored once the payment succeeded (events
     * may arrive out of order).
     */
    public function recordFailedPaymentAttempt(PaymentStatus $paymentStatus): void
    {
        if ($this->status === ReservationStatus::PENDING && $this->paymentStatus !== PaymentStatus::SUCCEEDED) {
            $this->paymentStatus = $paymentStatus;
        }
    }

    /**
     * True when a refund was requested or made: no second refund must be requested.
     */
    public function isRefundRequested(): bool
    {
        return in_array($this->refundStatus, [RefundStatus::PENDING, RefundStatus::REQUIRES_ACTION, RefundStatus::SUCCEEDED], true);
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
