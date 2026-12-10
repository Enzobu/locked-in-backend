<?php

namespace App\Booking\Infrastructure\Doctrine\Admin;

use App\Booking\Domain\Enum\ReservationStatus;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Filters of the admin reservation search (#88), read from the query
 * string. As everywhere in the admin API, an invalid value is ignored.
 */
final readonly class AdminReservationFilters
{
    public const PERIOD_CURRENT = 'current';
    public const PERIOD_UPCOMING = 'upcoming';
    public const PERIOD_PAST = 'past';
    public const PERIODS = [self::PERIOD_CURRENT, self::PERIOD_UPCOMING, self::PERIOD_PAST];

    /**
     * @param list<ReservationStatus> $statuses
     */
    public function __construct(
        // Public code (RES-42), id, or text in the customer's email, first or last name.
        public ?string $q = null,
        public array $statuses = [],
        public ?int $companyId = null,
        public ?int $lockerBayId = null,
        public ?int $lockerId = null,
        public ?int $customerId = null,
        // Reservations whose window overlaps [from, to].
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public ?string $period = null,
        public bool $overtimeOutstanding = false,
        public bool $disputed = false,
        public bool $openIncident = false,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function fromContext(array $context): self
    {
        $period = PaginatedCollection::stringFilter($context, 'period');

        return new self(
            q: PaginatedCollection::stringFilter($context, 'q'),
            statuses: self::statuses($context['filters']['status'] ?? null),
            companyId: PaginatedCollection::intFilter($context, 'companyId'),
            lockerBayId: PaginatedCollection::intFilter($context, 'lockerBayId'),
            lockerId: PaginatedCollection::intFilter($context, 'lockerId'),
            customerId: PaginatedCollection::intFilter($context, 'customerId'),
            from: self::date(PaginatedCollection::stringFilter($context, 'from')),
            to: self::date(PaginatedCollection::stringFilter($context, 'to')),
            period: \in_array($period, self::PERIODS, true) ? $period : null,
            overtimeOutstanding: PaginatedCollection::boolFilter($context, 'overtimeOutstanding'),
            disputed: PaginatedCollection::boolFilter($context, 'disputed'),
            openIncident: PaginatedCollection::boolFilter($context, 'openIncident'),
        );
    }

    /**
     * "status=confirmed,active", "status[]=confirmed&status[]=active" or a single status.
     *
     * @return list<ReservationStatus>
     */
    private static function statuses(mixed $value): array
    {
        $values = \is_array($value) ? $value : (\is_string($value) ? explode(',', $value) : []);
        $statuses = [];
        foreach ($values as $item) {
            $status = \is_string($item) ? ReservationStatus::tryFrom(strtolower(trim($item))) : null;
            if ($status !== null && !\in_array($status, $statuses, true)) {
                $statuses[] = $status;
            }
        }

        return $statuses;
    }

    private static function date(?string $value): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
