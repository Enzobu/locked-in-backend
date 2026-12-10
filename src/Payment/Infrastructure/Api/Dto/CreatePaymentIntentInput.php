<?php

namespace App\Payment\Infrastructure\Api\Dto;

use App\Identity\Domain\Entity\Customer;
use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntentCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/payments/intents.
 */
final class CreatePaymentIntentInput
{
    // IRI ("/api/lockers/12") or id ("12") of the locker.
    #[Assert\NotBlank(message: 'locker is required.', normalizer: 'trim')]
    public ?string $locker = null;

    #[Assert\NotNull(message: 'startsAt is required.')]
    public ?\DateTimeImmutable $startsAt = null;

    #[Assert\NotNull(message: 'endsAt is required.')]
    public ?\DateTimeImmutable $endsAt = null;

    /**
     * Consent to save the card and charge a possible overtime on it without
     * the customer being present (#92), shown with the terms of sale.
     */
    #[Assert\NotNull(message: 'offSessionConsent is required.')]
    #[Assert\IsTrue(message: 'offSessionConsent must be true: the card is saved to charge a possible overtime.')]
    public ?bool $offSessionConsent = null;

    /**
     * Only called on a validated input.
     *
     * @return CreatePaymentIntentCommand|null null when the locker reference is not a locker IRI or id
     */
    public function toCommand(Customer $customer): ?CreatePaymentIntentCommand
    {
        $lockerId = self::lockerId($this->locker);
        if ($lockerId === null) {
            return null;
        }

        return new CreatePaymentIntentCommand(
            customer: $customer,
            lockerId: $lockerId,
            startsAt: $this->startsAt ?? throw new \LogicException('startsAt must be validated before building the command.'),
            endsAt: $this->endsAt ?? throw new \LogicException('endsAt must be validated before building the command.'),
            offSessionConsent: $this->offSessionConsent === true,
        );
    }

    private static function lockerId(?string $reference): ?int
    {
        if ($reference === null || preg_match('#^(?:/api/lockers/)?([1-9]\d*)$#', trim($reference), $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }
}
