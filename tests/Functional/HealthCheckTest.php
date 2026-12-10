<?php

namespace App\Tests\Functional;

use Symfony\Component\HttpFoundation\Response;

/**
 * #80: /health is public (no JWT), answers 200 while the database is
 * reachable, and only accepts GET.
 */
final class HealthCheckTest extends AbstractApiTestCase
{
    public function testHealthIsPublicAndReportsOk(): void
    {
        $response = $this->client->request('GET', '/health');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(['status' => 'ok'], $response->toArray());
        self::assertStringContainsString('no-store', $response->getHeaders()['cache-control'][0]);
    }

    public function testHealthOnlyAcceptsGet(): void
    {
        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->client->request('POST', '/health')->getStatusCode());
    }
}
