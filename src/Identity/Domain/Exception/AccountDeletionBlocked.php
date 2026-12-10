<?php

namespace App\Identity\Domain\Exception;

/**
 * The account cannot be deleted yet: a reservation is still open (pending
 * payment, confirmed or in use) or a payment is being processed. The customer
 * cancels or closes the reservation first. Translated to HTTP 409.
 */
final class AccountDeletionBlocked extends \DomainException
{
    /**
     * @param list<int> $reservationIds
     */
    public function __construct(public readonly array $reservationIds)
    {
        parent::__construct(sprintf(
            'The account cannot be deleted while a reservation is open or a payment is being processed (reservation(s) %s). Cancel or close it first.',
            implode(', ', $reservationIds),
        ));
    }
}
