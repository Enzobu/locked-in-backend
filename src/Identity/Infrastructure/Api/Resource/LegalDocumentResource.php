<?php

namespace App\Identity\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Infrastructure\Api\Dto\AcceptLegalTermsInput;
use App\Identity\Infrastructure\Api\Dto\LegalAcceptancesOutput;
use App\Identity\Infrastructure\Api\Dto\LegalDocumentOutput;
use App\Identity\Infrastructure\Api\Processor\AcceptLegalTermsProcessor;
use App\Identity\Infrastructure\Api\Provider\LegalAcceptancesProvider;
use App\Identity\Infrastructure\Api\Provider\LegalDocumentsProvider;

/**
 * Legal documents (CGU, CGV, privacy policy) and their acceptance by the
 * customer (#92). See docs/architecture.md, "CGU, CGV et consentement".
 */
#[ApiResource(
    shortName: 'LegalDocument',
    operations: [
        new GetCollection(
            uriTemplate: '/legal/documents',
            name: 'api_legal_documents',
            output: LegalDocumentOutput::class,
            provider: LegalDocumentsProvider::class,
            paginationEnabled: false,
            openapi: new OpenApiOperation(
                summary: 'Legal documents in force',
                description: 'Public. The current version and URL of the terms of service, terms of sale and privacy policy. Registration and POST /api/customers/me/legal-acceptances must send these versions.',
            ),
        ),
        new Get(
            uriTemplate: '/customers/me/legal-acceptances',
            name: 'api_customer_legal_acceptances',
            security: "is_granted('ROLE_CUSTOMER')",
            output: LegalAcceptancesOutput::class,
            provider: LegalAcceptancesProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Legal documents accepted by the current customer',
                description: 'For each document: the version in force, the version the customer accepted and when. upToDate=false means a new version must be accepted before the next booking (POST /api/payments/intents answers 403).',
            ),
        ),
        new Post(
            uriTemplate: '/customers/me/legal-acceptances',
            name: 'api_customer_accept_legal_terms',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            input: AcceptLegalTermsInput::class,
            output: LegalAcceptancesOutput::class,
            read: false,
            processor: AcceptLegalTermsProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Accept the legal documents in force',
                description: 'acceptedVersions gives the version of each document the app displayed; they must be the versions in force (422 otherwise, the app must reload GET /api/legal/documents). Each acceptance is stored with its date.',
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
    normalizationContext: ['skip_null_values' => false],
)]
final class LegalDocumentResource
{
}
