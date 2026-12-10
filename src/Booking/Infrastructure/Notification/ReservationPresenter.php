<?php

namespace App\Booking\Infrastructure\Notification;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Identity\Domain\Entity\Address;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Formats a reservation for the emails and push notifications (#90, #93), in
 * the customer's language: dates in the display time zone (APP_TIMEZONE,
 * Europe/Paris by default; the database stores UTC), amounts in the
 * reservation's currency.
 *
 * Only scalars come out: the emails are rendered by the worker from a
 * serialized message, never from the entities.
 */
final class ReservationPresenter
{
    public function __construct(
        private readonly ReservationPricingService $pricing,
        #[Autowire(env: 'APP_TIMEZONE')]
        private readonly string $timezone,
        #[Autowire(env: 'CUSTOMER_APP_URL')]
        private readonly string $customerAppUrl,
    ) {
    }

    /**
     * @return array<string, scalar|null>
     */
    public function present(Reservation $reservation, string $locale): array
    {
        $locker = $reservation->getLocker();
        $bay = $locker?->getLockerBay();
        $address = $bay?->getCompany()?->getAddress();
        $currency = $reservation->getCurrency();

        return [
            'code' => $reservation->getPublicCode(),
            'lockerNumber' => $locker?->getNumber(),
            'bayName' => $bay?->getName(),
            'address' => $address !== null ? $this->address($address) : null,
            'startsAt' => $this->dateTime($reservation->getStartsAt(), $locale),
            'endsAt' => $this->dateTime($reservation->getEndsAt(), $locale),
            'endsAtTime' => $this->time($reservation->getEndsAt(), $locale),
            'actualEndsAt' => $this->dateTime($reservation->getActualEndsAt(), $locale),
            'cancelledAt' => $this->dateTime($reservation->getCancelledAt(), $locale),
            'amount' => $this->money($reservation->getPlannedAmountCents(), $currency, $locale),
            'overtimeMinutes' => $reservation->getOvertimeMinutes(),
            'overtimeAmount' => $this->money($reservation->getOvertimeAmountCents(), $currency, $locale),
            'overtimeStepAmount' => $locker !== null ? $this->money($this->pricing->overtimeStepAmountCents($locker), $currency, $locale) : null,
            'overtimeStepMinutes' => ReservationPricingService::OVERTIME_STEP_MINUTES,
            'graceMinutes' => ReservationPricingService::OVERTIME_GRACE_MINUTES,
            'refundAmount' => $this->money($reservation->getRefundAmountCents() > 0 ? $reservation->getRefundAmountCents() : $reservation->getPlannedAmountCents(), $currency, $locale),
            'link' => sprintf('%s/reservations/%d', rtrim($this->customerAppUrl, '/'), (int) $reservation->getId()),
        ];
    }

    private function address(Address $address): string
    {
        $street = trim(sprintf('%s %s', $address->getNumber() ?? '', $address->getStreet() ?? ''));
        $complement = $address->getComplement();
        if ($complement !== null && $complement !== '') {
            $street .= ' ('.$complement.')';
        }

        return $street.', '.$address->getCity();
    }

    public function dateTime(?\DateTimeImmutable $dateTime, string $locale): ?string
    {
        return $this->format($dateTime, $locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT);
    }

    public function time(?\DateTimeImmutable $dateTime, string $locale): ?string
    {
        return $this->format($dateTime, $locale, \IntlDateFormatter::NONE, \IntlDateFormatter::SHORT);
    }

    public function money(int $amountCents, string $currency, string $locale): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
        $formatted = $formatter->formatCurrency($amountCents / 100, strtoupper($currency));

        return $formatted !== false ? $formatted : sprintf('%.2f %s', $amountCents / 100, strtoupper($currency));
    }

    private function format(?\DateTimeImmutable $dateTime, string $locale, int $dateType, int $timeType): ?string
    {
        if ($dateTime === null) {
            return null;
        }

        $formatter = new \IntlDateFormatter($locale, $dateType, $timeType, $this->timezone);
        $formatted = $formatter->format($dateTime);

        return $formatted !== false ? $formatted : $dateTime->format(\DATE_ATOM);
    }
}
