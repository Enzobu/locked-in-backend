<?php

namespace App\Identity\Domain\Entity;

use App\Identity\Domain\Enum\LegalDocument;
use Doctrine\ORM\Mapping as ORM;

/**
 * Proof that a customer accepted a version of a legal document (#92), at
 * registration or when a new version is published. Append-only: a new
 * version adds a row, the history is kept, including after the account is
 * anonymized (the proof of the consent behind past charges).
 *
 * No repositoryClass: persistence goes through LegalAcceptanceRepositoryInterface.
 */
#[ORM\Entity]
#[ORM\Table(name: 'legal_acceptance')]
#[ORM\UniqueConstraint(name: 'UNIQ_LEGAL_ACCEPTANCE_VERSION', fields: ['customer', 'document', 'version'])]
class LegalAcceptance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Customer $customer,
        #[ORM\Column(length: 32, enumType: LegalDocument::class)]
        private LegalDocument $document,
        #[ORM\Column(length: 32)]
        private string $version,
        #[ORM\Column]
        private \DateTimeImmutable $acceptedAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getDocument(): LegalDocument
    {
        return $this->document;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getAcceptedAt(): \DateTimeImmutable
    {
        return $this->acceptedAt;
    }
}
