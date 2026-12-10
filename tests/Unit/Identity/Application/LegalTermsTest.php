<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Legal\LegalDocumentCatalog;
use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\LegalDocument;
use App\Identity\Domain\Exception\InvalidLegalAcceptance;
use App\Identity\Domain\Exception\LegalTermsNotAccepted;
use App\Tests\Double\Identity\InMemoryLegalAcceptanceRepository;
use App\Tests\Double\Identity\LegalFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LegalTerms::class)]
#[CoversClass(LegalDocumentCatalog::class)]
final class LegalTermsTest extends TestCase
{
    private InMemoryLegalAcceptanceRepository $acceptances;
    private Customer $customer;

    protected function setUp(): void
    {
        $this->acceptances = new InMemoryLegalAcceptanceRepository();
        $this->customer = (new Customer())->setEmail('ada@test.com');
    }

    public function testAcceptingRecordsEveryDocumentWithItsDate(): void
    {
        $now = new \DateTimeImmutable('2026-12-11 10:00');

        LegalFixtures::terms($this->acceptances)->accept($this->customer, LegalFixtures::CURRENT_VERSIONS, $now);

        self::assertCount(3, $this->acceptances->acceptances);
        foreach (LegalFixtures::terms($this->acceptances)->status($this->customer) as $status) {
            self::assertTrue($status->isUpToDate());
            self::assertSame('v1', $status->acceptedVersion);
            self::assertEquals($now, $status->acceptedAt);
        }
        LegalFixtures::terms($this->acceptances)->assertAccepted($this->customer);
    }

    public function testAcceptingTwiceKeepsTheFirstAcceptance(): void
    {
        $terms = LegalFixtures::terms($this->acceptances);
        $terms->accept($this->customer, LegalFixtures::CURRENT_VERSIONS, new \DateTimeImmutable('2026-12-11'));
        $terms->accept($this->customer, LegalFixtures::CURRENT_VERSIONS, new \DateTimeImmutable('2026-12-12'));

        self::assertCount(3, $this->acceptances->acceptances);
        self::assertEquals(new \DateTimeImmutable('2026-12-11'), $terms->status($this->customer)[0]->acceptedAt);
    }

    public function testANewVersionMustBeAcceptedAgainAndKeepsTheHistory(): void
    {
        LegalFixtures::terms($this->acceptances)->accept($this->customer, LegalFixtures::CURRENT_VERSIONS, new \DateTimeImmutable());
        $v2 = LegalFixtures::terms($this->acceptances, 'v2');

        try {
            $v2->assertAccepted($this->customer);
            self::fail('A new version must be accepted.');
        } catch (LegalTermsNotAccepted $e) {
            self::assertSame(LegalDocument::cases(), $e->pending);
        }
        self::assertSame('v1', $v2->status($this->customer)[0]->acceptedVersion);
        self::assertSame('v2', $v2->status($this->customer)[0]->current->version);

        $v2->accept($this->customer, ['terms_of_service' => 'v2', 'terms_of_sale' => 'v2', 'privacy_policy' => 'v2'], new \DateTimeImmutable());

        $v2->assertAccepted($this->customer);
        self::assertCount(6, $this->acceptances->acceptances);
    }

    public function testOutdatedMissingOrUnknownVersionsAreRefused(): void
    {
        $terms = LegalFixtures::terms($this->acceptances);

        foreach ([
            ['terms_of_service' => 'v0', 'terms_of_sale' => 'v1', 'privacy_policy' => 'v1'],
            ['terms_of_service' => 'v1', 'terms_of_sale' => 'v1'],
            LegalFixtures::CURRENT_VERSIONS + ['cookies' => 'v1'],
            [],
        ] as $versions) {
            try {
                $terms->accept($this->customer, $versions, new \DateTimeImmutable());
                self::fail('Only the current versions can be accepted.');
            } catch (InvalidLegalAcceptance) {
            }
        }

        self::assertSame([], $this->acceptances->acceptances);
    }

    public function testACatalogWithoutEveryDocumentIsAConfigurationError(): void
    {
        $this->expectException(\LogicException::class);

        new LegalDocumentCatalog(['terms_of_service' => ['version' => 'v1', 'url' => 'https://example.com']]);
    }
}
