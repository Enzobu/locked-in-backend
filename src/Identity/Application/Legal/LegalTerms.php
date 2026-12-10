<?php

namespace App\Identity\Application\Legal;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Enum\LegalDocument;
use App\Identity\Domain\Exception\InvalidLegalAcceptance;
use App\Identity\Domain\Exception\LegalTermsNotAccepted;
use App\Identity\Domain\Repository\LegalAcceptanceRepositoryInterface;

/**
 * Acceptance of the legal documents (#92): the terms of service (CGU), the
 * terms of sale (CGV) and the privacy policy.
 *
 * The app sends the versions it displayed; they must be the versions in
 * force, so the record proves which text was accepted. Each acceptance is
 * stored with its date (LegalAcceptance). A customer who has not accepted
 * the current version of every document cannot book (assertAccepted()).
 */
final class LegalTerms
{
    public function __construct(
        private readonly LegalDocumentCatalog $catalog,
        private readonly LegalAcceptanceRepositoryInterface $acceptances,
    ) {
    }

    /**
     * Checks that $acceptedVersions holds the current version of every document.
     *
     * @param array<string, string> $acceptedVersions version by document ("terms_of_service" => "2026-12-11")
     *
     * @throws InvalidLegalAcceptance
     */
    public function assertCurrentVersions(array $acceptedVersions): void
    {
        $expected = [];
        foreach ($this->catalog->all() as $current) {
            $expected[$current->document->value] = $current->version;
        }

        $unknown = array_diff(array_keys($acceptedVersions), array_keys($expected));
        if ($unknown !== []) {
            throw new InvalidLegalAcceptance(sprintf('Unknown legal document: %s.', implode(', ', $unknown)), $expected);
        }

        foreach ($expected as $document => $version) {
            if (($acceptedVersions[$document] ?? null) !== $version) {
                throw new InvalidLegalAcceptance(sprintf('The current version of %s (%s) must be accepted.', $document, $version), $expected);
            }
        }
    }

    /**
     * Records the acceptance of the current version of every document.
     *
     * @param array<string, string> $acceptedVersions
     *
     * @throws InvalidLegalAcceptance
     */
    public function accept(Customer $customer, array $acceptedVersions, \DateTimeImmutable $now): void
    {
        $this->assertCurrentVersions($acceptedVersions);

        foreach ($this->catalog->all() as $current) {
            $this->acceptances->add(new LegalAcceptance($customer, $current->document, $current->version, $now));
        }
    }

    /**
     * @return list<LegalDocumentStatus>
     */
    public function status(Customer $customer): array
    {
        $latest = $this->acceptances->findLatestByCustomer($customer);

        return array_map(static function (CurrentLegalDocument $current) use ($latest): LegalDocumentStatus {
            $accepted = $latest[$current->document->value] ?? null;

            return new LegalDocumentStatus($current, $accepted?->getVersion(), $accepted?->getAcceptedAt());
        }, $this->catalog->all());
    }

    /**
     * @throws LegalTermsNotAccepted when a document is not accepted in its current version
     */
    public function assertAccepted(Customer $customer): void
    {
        $pending = array_values(array_map(
            static fn (LegalDocumentStatus $status): LegalDocument => $status->current->document,
            array_filter($this->status($customer), static fn (LegalDocumentStatus $status): bool => !$status->isUpToDate()),
        ));

        if ($pending !== []) {
            throw new LegalTermsNotAccepted($pending);
        }
    }
}
