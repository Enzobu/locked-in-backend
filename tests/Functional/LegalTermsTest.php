<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\LegalAcceptance;
use Symfony\Component\HttpFoundation\Response;

/**
 * Legal documents in force and their acceptance by the customer (#92).
 */
final class LegalTermsTest extends AbstractApiTestCase
{
    public function testTheDocumentsInForceArePublic(): void
    {
        $response = $this->client->request('GET', '/api/legal/documents', ['headers' => ['Accept' => 'application/json']]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $documents = $response->toArray();
        self::assertSame(['terms_of_service', 'terms_of_sale', 'privacy_policy'], array_column($documents, 'document'));
        foreach ($documents as $document) {
            self::assertSame(['document', 'version', 'url'], array_keys($document));
            self::assertSame($this->currentLegalVersions()[$document['document']], $document['version']);
            self::assertStringStartsWith('http', $document['url']);
        }
    }

    public function testACustomerSeesWhatTheyAccepted(): void
    {
        $token = $this->tokenFor($this->createCustomer());

        $response = $this->client->request('GET', '/api/customers/me/legal-acceptances', ['headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertTrue($body['upToDate']);
        self::assertCount(3, $body['documents']);
        self::assertSame(['document', 'currentVersion', 'url', 'acceptedVersion', 'acceptedAt', 'upToDate'], array_keys($body['documents'][0]));
        self::assertSame($body['documents'][0]['currentVersion'], $body['documents'][0]['acceptedVersion']);
    }

    public function testACustomerAcceptsTheVersionsInForceThenCanBook(): void
    {
        $this->useInMemoryPaymentGateway();
        $customer = $this->createCustomer(acceptLegalTerms: false);
        $token = $this->tokenFor($customer);
        $locker = $this->createLocker();

        $status = $this->client->request('GET', '/api/customers/me/legal-acceptances', ['headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']])->toArray();
        self::assertFalse($status['upToDate']);
        self::assertNull($status['documents'][0]['acceptedVersion']);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->getStatusCode());

        $outdated = $this->authedRequest('POST', '/api/customers/me/legal-acceptances', $token, ['acceptedVersions' => ['terms_of_sale' => 'old'] + $this->currentLegalVersions()]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $outdated->getStatusCode());

        $accepted = $this->authedRequest('POST', '/api/customers/me/legal-acceptances', $token, ['acceptedVersions' => $this->currentLegalVersions()]);
        self::assertSame(Response::HTTP_OK, $accepted->getStatusCode());
        self::assertTrue($accepted->toArray()['upToDate']);
        self::assertSame(3, $this->em->getRepository(LegalAcceptance::class)->count(['customer' => $customer->getId()]));

        self::assertSame(Response::HTTP_CREATED, $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->getStatusCode());
    }

    public function testAcceptingRequiresAnAuthenticatedCustomer(): void
    {
        $response = $this->client->request('POST', '/api/customers/me/legal-acceptances', ['json' => ['acceptedVersions' => $this->currentLegalVersions()]]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }
}
