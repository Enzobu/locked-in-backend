<?php

namespace App\Booking\Domain\Exception;

/**
 * A refund amount out of bounds: at least 1 cent, at most what is left to
 * refund. Translated into a 422.
 */
final class InvalidRefundAmount extends \DomainException
{
    public function __construct(public readonly int $refundableAmountCents)
    {
        parent::__construct(sprintf('The refund amount must be between 1 and %d cents (what is left to refund).', $refundableAmountCents));
    }
}
