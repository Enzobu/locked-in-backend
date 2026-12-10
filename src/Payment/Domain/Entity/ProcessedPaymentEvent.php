<?php

namespace App\Payment\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * An event of the payment provider already handled (#82). Its id is the
 * provider's event id: a redelivered or replayed event is recognised and
 * acknowledged without being handled twice.
 *
 * Written by ProcessedPaymentEventRepositoryInterface::markProcessed() only,
 * forgotten after the retention period by PurgeProcessedPaymentEvents.
 */
#[ORM\Entity]
#[ORM\Table(name: 'processed_payment_event')]
#[ORM\Index(name: 'idx_processed_payment_event_processed_at', columns: ['processed_at'])]
class ProcessedPaymentEvent
{
    public function __construct(
        // Provider event id ("evt_…").
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        private string $eventId,
        #[ORM\Column(length: 100)]
        private string $type,
        #[ORM\Column]
        private \DateTimeImmutable $processedAt,
    ) {
    }

    public function getEventId(): string
    {
        return $this->eventId;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getProcessedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }
}
