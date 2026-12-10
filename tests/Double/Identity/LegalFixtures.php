<?php

namespace App\Tests\Double\Identity;

use App\Identity\Application\Legal\LegalDocumentCatalog;
use App\Identity\Application\Legal\LegalTerms;

/**
 * Legal documents of the unit tests (#92): every document in version "v1".
 */
final class LegalFixtures
{
    public const VERSION = 'v1';

    /** @var array<string, string> the versions in force, as the app sends them */
    public const CURRENT_VERSIONS = [
        'terms_of_service' => self::VERSION,
        'terms_of_sale' => self::VERSION,
        'privacy_policy' => self::VERSION,
    ];

    public static function catalog(string $version = self::VERSION): LegalDocumentCatalog
    {
        return new LegalDocumentCatalog([
            'terms_of_service' => ['version' => $version, 'url' => 'https://example.com/legal/terms-of-service'],
            'terms_of_sale' => ['version' => $version, 'url' => 'https://example.com/legal/terms-of-sale'],
            'privacy_policy' => ['version' => $version, 'url' => 'https://example.com/legal/privacy-policy'],
        ]);
    }

    public static function terms(InMemoryLegalAcceptanceRepository $acceptances, string $version = self::VERSION): LegalTerms
    {
        return new LegalTerms(self::catalog($version), $acceptances);
    }
}
