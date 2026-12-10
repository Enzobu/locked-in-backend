<?php

namespace App\Notification\Domain\Entity;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Enum\NotificationCategory;
use Doctrine\ORM\Mapping as ORM;

/**
 * The push notifications a customer accepts (#93). Every category is on by
 * default: a customer without a row gets them all.
 *
 * Only push notifications are concerned: the emails (receipt, reminder,
 * overtime, cancellation and refund) are transactional and always sent.
 */
#[ORM\Entity]
#[ORM\Table(name: 'notification_preferences')]
class NotificationPreferences
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Customer $customer;

    #[ORM\Column(options: ['default' => true])]
    private bool $reservationReminders = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $reservationUpdates = true;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Customer $customer)
    {
        $this->customer = $customer;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function hasReservationReminders(): bool
    {
        return $this->reservationReminders;
    }

    public function hasReservationUpdates(): bool
    {
        return $this->reservationUpdates;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * A null value leaves the preference unchanged.
     */
    public function change(?bool $reservationReminders, ?bool $reservationUpdates, \DateTimeImmutable $now): void
    {
        $this->reservationReminders = $reservationReminders ?? $this->reservationReminders;
        $this->reservationUpdates = $reservationUpdates ?? $this->reservationUpdates;
        $this->updatedAt = $now;
    }

    public function allows(NotificationCategory $category): bool
    {
        return match ($category) {
            NotificationCategory::RESERVATION_REMINDERS => $this->reservationReminders,
            NotificationCategory::RESERVATION_UPDATES => $this->reservationUpdates,
        };
    }
}
