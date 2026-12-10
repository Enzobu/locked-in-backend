<?php

namespace App\Payment\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Last number given in a series of documents ("FA-2026", "AV-2026"), #91.
 *
 * Incremented under a row lock in the transaction that inserts the document
 * (InvoiceRepositoryInterface::nextNumber()): a rolled back issue gives its
 * number back, so the series has no gaps, and two issues never get the same
 * number.
 */
#[ORM\Entity]
#[ORM\Table(name: 'invoice_sequence')]
class InvoiceSequence
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 20)]
        private string $series,
        #[ORM\Column]
        private int $lastNumber = 0,
    ) {
    }

    public function getSeries(): string
    {
        return $this->series;
    }

    public function getLastNumber(): int
    {
        return $this->lastNumber;
    }
}
